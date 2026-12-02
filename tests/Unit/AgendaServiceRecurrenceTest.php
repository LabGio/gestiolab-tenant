<?php

namespace Tests\Unit;

use App\Models\AgendaItem;
use App\Services\AgendaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgendaServiceRecurrenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpTenantContext();
    }

    public function test_it_creates_the_next_recurring_item_when_completed(): void
    {
        $agendaItem = AgendaItem::query()->create([
            'customer_name' => 'Cliente test',
            'reason' => 'Chiamata periodica',
            'scheduled_at' => '2026-08-01 08:00:00',
            'due_at' => '2026-08-01 10:00:00',
            'status' => AgendaItem::STATUS_COMPLETED,
            'recurrence_frequency' => AgendaItem::RECURRENCE_WEEKLY,
            'visibility_scope' => AgendaItem::VISIBILITY_ADMIN_ONLY,
            'send_login_alert' => true,
            'send_email' => false,
        ]);

        $agendaItem->reminders()->create(['offset_minutes' => 60]);

        $nextItem = app(AgendaService::class)->createNextRecurringItem($agendaItem);

        $this->assertNotNull($nextItem);
        $this->assertSame(2, AgendaItem::query()->count());
        $this->assertSame(AgendaItem::STATUS_OPEN, $nextItem->status);
        $this->assertSame(AgendaItem::RECURRENCE_WEEKLY, $nextItem->recurrence_frequency);
        $this->assertSame($agendaItem->id, $nextItem->recurrence_parent_id);
        $this->assertSame('2026-08-08 08:00:00', $nextItem->scheduled_at?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-08-08 10:00:00', $nextItem->due_at?->format('Y-m-d H:i:s'));
        $this->assertSame([60], $nextItem->fresh('reminders')->reminder_offsets);
    }

    public function test_it_does_not_create_duplicate_recurring_items_for_the_same_source(): void
    {
        $agendaItem = AgendaItem::query()->create([
            'customer_name' => 'Cliente test',
            'reason' => 'Visita annuale',
            'scheduled_at' => '2026-08-01 08:00:00',
            'status' => AgendaItem::STATUS_COMPLETED,
            'recurrence_frequency' => AgendaItem::RECURRENCE_YEARLY,
            'visibility_scope' => AgendaItem::VISIBILITY_ADMIN_ONLY,
            'send_login_alert' => true,
            'send_email' => false,
        ]);

        $service = app(AgendaService::class);

        $first = $service->createNextRecurringItem($agendaItem);
        $second = $service->createNextRecurringItem($agendaItem->fresh());

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame(2, AgendaItem::query()->count());
    }
}
