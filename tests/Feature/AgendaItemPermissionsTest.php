<?php

namespace Tests\Feature;

use App\Models\AgendaItem;
use App\Models\Agent;
use App\Models\Customer;
use App\Models\User;
use App\Models\Worker;
use App\Services\AgendaService;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AgendaItemPermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTenantContext();
    }

    public function test_agent_can_manage_only_owned_or_specifically_assigned_items(): void
    {
        $agent = $this->makeAgent('agent1@example.test');
        $otherAgent = $this->makeAgent('agent2@example.test');

        $owned = $this->makeAgendaItem([
            'visibility_scope' => AgendaItem::VISIBILITY_EVERYONE,
        ], $agent);

        $specific = $this->makeAgendaItem([
            'visibility_scope' => AgendaItem::VISIBILITY_ADMIN_AGENT,
            'assigned_agent_id' => $agent->id,
        ], $otherAgent);

        $genericVisible = $this->makeAgendaItem([
            'visibility_scope' => AgendaItem::VISIBILITY_ADMIN_AGENTS,
        ], User::factory()->create());

        $this->assertTrue($owned->canBeManagedByAgent($agent));
        $this->assertTrue($specific->canBeManagedByAgent($agent));
        $this->assertFalse($genericVisible->canBeManagedByAgent($agent));

        $visibleIds = AgendaItem::query()->visibleToAgent($agent)->pluck('id')->all();
        $manageableIds = AgendaItem::query()->manageableByAgent($agent)->pluck('id')->all();

        $this->assertContains($owned->id, $visibleIds);
        $this->assertContains($specific->id, $visibleIds);
        $this->assertContains($genericVisible->id, $visibleIds);
        $this->assertContains($owned->id, $manageableIds);
        $this->assertContains($specific->id, $manageableIds);
        $this->assertNotContains($genericVisible->id, $manageableIds);
    }

    public function test_worker_can_manage_only_owned_or_specifically_assigned_items(): void
    {
        $worker = $this->makeWorker('worker1@example.test');
        $otherWorker = $this->makeWorker('worker2@example.test');

        $owned = $this->makeAgendaItem([
            'visibility_scope' => AgendaItem::VISIBILITY_EVERYONE,
        ], $worker);

        $specific = $this->makeAgendaItem([
            'visibility_scope' => AgendaItem::VISIBILITY_ADMIN_WORKER,
            'assigned_worker_id' => $worker->id,
        ], $otherWorker);

        $genericVisible = $this->makeAgendaItem([
            'visibility_scope' => AgendaItem::VISIBILITY_ADMIN_WORKERS,
        ], User::factory()->create());

        $this->assertTrue($owned->canBeManagedByWorker($worker));
        $this->assertTrue($specific->canBeManagedByWorker($worker));
        $this->assertFalse($genericVisible->canBeManagedByWorker($worker));

        $visibleIds = AgendaItem::query()->visibleToWorker($worker)->pluck('id')->all();
        $manageableIds = AgendaItem::query()->manageableByWorker($worker)->pluck('id')->all();

        $this->assertContains($owned->id, $visibleIds);
        $this->assertContains($specific->id, $visibleIds);
        $this->assertContains($genericVisible->id, $visibleIds);
        $this->assertContains($owned->id, $manageableIds);
        $this->assertContains($specific->id, $manageableIds);
        $this->assertNotContains($genericVisible->id, $manageableIds);
    }

    public function test_reminder_recipients_include_admins_and_specific_assignee(): void
    {
        Role::findOrCreate('admin');

        $admin = User::factory()->create(['email' => 'admin@example.test']);
        $admin->assignRole('admin');

        $agent = $this->makeAgent('assigned-agent@example.test');

        $agendaItem = $this->makeAgendaItem([
            'visibility_scope' => AgendaItem::VISIBILITY_ADMIN_AGENT,
            'assigned_agent_id' => $agent->id,
            'send_email' => true,
        ], $admin);

        $recipients = app(AgendaService::class)->resolveEmailRecipients($agendaItem);
        $emails = array_column($recipients, 'email');

        $this->assertContains('admin@example.test', $emails);
        $this->assertContains('assigned-agent@example.test', $emails);
        $this->assertCount(2, $emails);
    }

    public function test_agenda_dates_are_converted_between_display_timezone_and_utc(): void
    {
        config()->set('app.timezone', 'UTC');
        config()->set('app.display_timezone', 'Europe/Rome');

        $scheduledAt = AgendaItem::parseDisplayDateTime('2026-05-05T15:00');

        $this->assertNotNull($scheduledAt);
        $this->assertSame('2026-05-05 13:00', $scheduledAt->format('Y-m-d H:i'));

        $agendaItem = new AgendaItem([
            'scheduled_at' => $scheduledAt,
            'due_at' => $scheduledAt->copy()->addHour(),
            'status' => AgendaItem::STATUS_OPEN,
        ]);

        $reminder = $agendaItem->reminders()->make([
            'offset_minutes' => 60,
        ]);
        $reminder->setRelation('agendaItem', $agendaItem);

        $this->assertSame('2026-05-05T15:00', $agendaItem->scheduledAtForFormValue());
        $this->assertSame('05/05/2026 15:00', $agendaItem->scheduledAtForDisplay());
        $this->assertSame('05/05/2026 16:00', $agendaItem->dueAtForDisplay());
        $this->assertSame('2026-05-05 12:00', $reminder->dueAt()?->format('Y-m-d H:i'));
        $this->assertSame('2026-05-05 14:00', $reminder->dueAtLocal()?->format('Y-m-d H:i'));
    }

    private function makeAgendaItem(array $attributes, object $actor): AgendaItem
    {
        $agendaItem = new AgendaItem(array_merge([
            'reason' => 'Richiamo cliente',
            'scheduled_at' => now()->addHour(),
            'status' => AgendaItem::STATUS_OPEN,
            'visibility_scope' => AgendaItem::VISIBILITY_ADMIN_ONLY,
            'subject_id' => Customer::factory()->create()->id,
            'send_login_alert' => true,
            'send_email' => false,
        ], $attributes));

        $agendaItem->markCreatedBy($actor);
        $agendaItem->save();

        return $agendaItem->fresh();
    }

    private function makeAgent(string $email): Agent
    {
        $agent = new Agent([
            'name' => 'Agent ' . $email,
            'email' => $email,
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $agent->tenant()->associate(app(TenantContext::class)->current());
        $agent->save();

        return $agent;
    }

    private function makeWorker(string $email): Worker
    {
        $worker = new Worker([
            'name' => 'Worker ' . $email,
            'email' => $email,
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $worker->tenant()->associate(app(TenantContext::class)->current());
        $worker->save();

        return $worker;
    }
}
