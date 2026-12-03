<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Jobs\RunTenantAutomation;
use App\Models\Customer;
use App\Models\CustomerSubscription;
use App\Models\PlatformAccount;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantAssistanceSettings;
use App\Models\TenantMailDelivery;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TenantContext;
use App\Services\AssistanceNotificationService;
use App\Services\AgendaService;
use App\Services\ReliableTenantMail;
use App\Services\TenantAutomationDispatcher;
use App\Services\TicketInvoicingService;
use App\Support\TenantTransitionLock;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenantAssistanceSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_expiration_command_only_changes_the_selected_company(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->once();
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        $a->featureSettings()->update(['assistance' => true]);
        $subscriptions = [];

        foreach ([$a, $b] as $tenant) {
            $subscriptions[] = app(TenantContext::class)->runForJob($tenant->id, function () {
                $customer = Customer::factory()->create();
                $plan = Subscription::create([
                    'name' => 'Assistenza', 'type' => 'hourly', 'monthly_hours' => 2,
                    'price' => 100, 'hourly_rate' => 50, 'duration_months' => 1, 'is_active' => true,
                ]);
                return CustomerSubscription::create([
                    'customer_id' => $customer->id, 'subscription_id' => $plan->id,
                    'start_date' => now()->subDays(30), 'end_date' => now()->subDay(),
                    'monthly_hours' => 2, 'remaining_minutes' => 30, 'deferred_minutes' => 0,
                    'negative_minutes_limit' => 0, 'extra_billing_mode' => 'invoice_immediate',
                    'expiration_policy' => 'expire', 'status' => 'active',
                ]);
            });
        }

        $this->assertSame(0, Artisan::call('assistance:expire-subscriptions', ['--tenant' => (string) $a->id]));
        $this->assertDatabaseHas('customer_subscriptions', ['id' => $subscriptions[0]->id, 'status' => 'expired']);
        $this->assertDatabaseHas('customer_subscriptions', ['id' => $subscriptions[1]->id, 'status' => 'active']);
        $this->expectException(\LogicException::class);
        app(TenantContext::class)->current();
    }

    public function test_agenda_command_resolves_its_service_inside_the_selected_context_and_reports_failures(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->once();
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $tenant->featureSettings()->update(['agenda' => true]);
        $this->app->bind(AgendaService::class, function () use ($tenant) {
            $this->assertSame($tenant->id, app(TenantContext::class)->current()->id);
            return \Mockery::mock(AgendaService::class, function ($mock) {
                $mock->shouldReceive('sendDueReminderEmails')->once()->with(false)
                    ->andReturn(['due' => 1, 'sent' => 0, 'skipped' => 0, 'failed' => 1]);
            });
        });

        $this->assertSame(1, Artisan::call('agenda:send-reminder-emails', ['--tenant' => (string) $tenant->id]));
    }

    public function test_commands_reject_missing_tenant_and_disabled_module(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->times(3);
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $tenant->featureSettings()->update(['assistance' => false]);

        try {
            Artisan::call('assistance:expire-subscriptions');
            $this->fail('Il tenant deve essere obbligatorio.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('--tenant', $exception->getMessage());
        }

        try {
            Artisan::call('assistance:expire-subscriptions', ['--tenant' => (string) $tenant->id]);
            $this->fail('Il modulo disabilitato deve impedire il comando.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Modulo aziendale non abilitato', $exception->getMessage());
        }

        $tenant->update(['status' => Tenant::STATUS_SUSPENDED]);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        Artisan::call('assistance:expire-subscriptions', ['--tenant' => (string) $tenant->id]);
    }

    public function test_queued_automation_resolves_and_clears_the_tenant_context(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->twice();
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $tenant->featureSettings()->update(['assistance' => true]);
        Bus::dispatchSync(new RunTenantAutomation($tenant->id, 'assistance-expire'));

        $this->expectException(\LogicException::class);
        app(TenantContext::class)->current();
    }

    public function test_dispatcher_respects_daily_schedule_modules_and_pending_work(): void
    {
        $queueName = 'tenant-dispatch-test-'.Str::uuid();
        config([
            'app.timezone' => 'UTC',
            'queue.default' => 'database',
            'queue.connections.database.queue' => $queueName,
            'queue.connections.database.retry_after' => 360,
        ]);
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $tenant->featureSettings()->update(['assistance' => true, 'agenda' => false]);
        $disabled = Tenant::create(['name' => 'B', 'status' => 'active']);
        $disabled->featureSettings()->update(['assistance' => false, 'agenda' => false]);
        $suspended = Tenant::create(['name' => 'C', 'status' => 'suspended']);
        $suspended->featureSettings()->update(['assistance' => true, 'agenda' => true]);
        $dispatcher = app(TenantAutomationDispatcher::class);

        $this->assertSame(0, $dispatcher->dispatchForTenant($tenant, Carbon::parse('2026-12-03 07:49:00', 'UTC')));
        $this->assertSame(1, $dispatcher->dispatchForTenant($tenant, Carbon::parse('2026-12-03 07:50:00', 'UTC')));
        $this->assertSame(0, $dispatcher->dispatchForTenant($tenant, Carbon::parse('2026-12-03 07:50:00', 'UTC')));
        $this->assertSame(1, $dispatcher->dispatchForTenant($tenant, Carbon::parse('2026-12-03 08:00:00', 'UTC')));
        $this->assertSame(0, $dispatcher->dispatchForTenant($disabled, Carbon::parse('2026-12-03 08:00:00', 'UTC')));
        $this->assertSame(0, $dispatcher->dispatchForTenant($suspended, Carbon::parse('2026-12-03 08:00:00', 'UTC')));
        $this->assertSame(2, DB::table('jobs')->where('queue', $queueName)->count());

        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->twice();
        Queue::connection('database')->pop($queueName)->fire();
        $this->assertDatabaseHas('tenant_automation_schedules', [
            'tenant_id' => $tenant->id, 'automation' => 'assistance-expire', 'pending_token' => null,
        ]);
        $this->assertSame(0, $dispatcher->dispatchForTenant($tenant, Carbon::parse('2026-12-03 08:10:00', 'UTC')));
        $this->assertSame(1, $dispatcher->dispatchForTenant($tenant, Carbon::parse('2026-12-04 07:50:00', 'UTC')));
    }

    public function test_agenda_dispatch_waits_for_previous_job_before_next_slot(): void
    {
        $queueName = 'tenant-dispatch-test-'.Str::uuid();
        config([
            'app.timezone' => 'UTC',
            'queue.default' => 'database',
            'queue.connections.database.queue' => $queueName,
            'queue.connections.database.retry_after' => 360,
        ]);
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $tenant->featureSettings()->update(['assistance' => false, 'agenda' => true]);
        $dispatcher = app(TenantAutomationDispatcher::class);
        $this->assertSame(1, $dispatcher->dispatchForTenant($tenant, Carbon::parse('2026-12-03 08:00:00', 'UTC')));
        $this->assertSame(0, $dispatcher->dispatchForTenant($tenant, Carbon::parse('2026-12-03 08:05:00', 'UTC')));

        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->twice();
        $this->mock(AgendaService::class)->shouldReceive('sendDueReminderEmails')->once()
            ->andReturn(['due' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0]);
        Queue::connection('database')->pop($queueName)->fire();
        $this->assertSame(1, $dispatcher->dispatchForTenant($tenant, Carbon::parse('2026-12-03 08:05:00', 'UTC')));
        $this->assertSame(0, $dispatcher->dispatchForTenant($tenant, Carbon::parse('2026-12-03 08:05:00', 'UTC')));
    }

    public function test_failed_automation_keeps_schedule_pending_until_retries_are_exhausted(): void
    {
        $queueName = 'tenant-retry-test-'.Str::uuid();
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $tenant->featureSettings()->update(['assistance' => true]);
        $token = (string) Str::uuid();
        DB::table('tenant_automation_schedules')->insert([
            'tenant_id' => $tenant->id, 'automation' => 'assistance-notify',
            'last_slot' => '2026-12-03', 'pending_token' => $token,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $queue = Queue::connection('database');
        $queue->push(new RunTenantAutomation($tenant->id, 'assistance-notify', $token), '', $queueName);
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->times(6);
        $this->mock(AssistanceNotificationService::class)->shouldReceive('notifySubscriptions')->times(3)
            ->andReturn(['expired' => 0, 'expiring' => 0, 'low' => 0, 'depleted' => 0, 'failed' => 1]);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $job = $queue->pop($queueName);
            try {
                $job->fire();
                $this->fail('Il job deve propagare il fallimento.');
            } catch (\RuntimeException $exception) {
                $this->assertStringContainsString('non riuscita', $exception->getMessage());
                if ($attempt < 3) {
                    $this->assertDatabaseHas('tenant_automation_schedules', [
                        'tenant_id' => $tenant->id, 'automation' => 'assistance-notify', 'pending_token' => $token,
                    ]);
                    $job->release(0);
                } else {
                    $job->fail($exception);
                }
            }
        }
        $this->assertDatabaseHas('tenant_automation_schedules', [
            'tenant_id' => $tenant->id, 'automation' => 'assistance-notify', 'pending_token' => null,
        ]);
    }

    public function test_only_platform_can_resolve_uncertain_mail(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $delivery = TenantMailDelivery::create([
            'tenant_id' => $tenant->id, 'kind' => 'assistance.expiring', 'subject_id' => 1,
            'identity' => hash('sha256', 'test-identity'), 'recipient' => 'customer@example.test',
            'status' => 'uncertain',
        ]);
        $this->actingAs(User::factory()->create(['tenant_id' => $tenant->id]))
            ->post(route('platform.mail.resolve', $delivery), ['resolution' => 'sent'])
            ->assertRedirect(route('login'));
        $this->assertSame('uncertain', $delivery->fresh()->status);

        $platform = PlatformAccount::create([
            'name' => 'Piattaforma', 'email' => 'platform@example.test',
            'password' => 'PasswordTest!123', 'is_active' => true,
        ]);
        $platform->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));
        $this->actingAs($platform, 'platform')->get(route('platform.index'))
            ->assertOk()->assertSee('customer@example.test');
        $this->post(route('platform.mail.resolve', $delivery), ['resolution' => 'sent'])
            ->assertRedirect(route('platform.index'))->assertSessionHas('success');
        $this->assertSame('sent', $delivery->fresh()->status);
        $this->post(route('platform.mail.resolve', $delivery), ['resolution' => 'retry_authorized'])
            ->assertSessionHasErrors('mail');
    }

    public function test_platform_provisions_default_assistance_settings_without_test_fixture(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        Notification::fake();
        Role::findOrCreate('admin', 'web');
        $platform = PlatformAccount::create([
            'name' => 'Piattaforma', 'email' => 'platform@example.test',
            'password' => 'PasswordTest!123', 'is_active' => true,
        ]);
        $platform->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));
        $this->actingAs($platform, 'platform');

        Tenant::withoutEvents(fn () => $this->post(route('platform.tenants.store'), [
            'tenant_name' => 'A', 'admin_name' => 'Admin', 'admin_email' => 'admin@example.test',
            'features_present' => '1',
        ])->assertRedirect(route('platform.index'))->assertSessionHas('success'));
        $tenant = Tenant::where('name', 'A')->sole();
        $this->assertDatabaseHas('tenant_assistance_settings', [
            'tenant_id' => $tenant->id, ...TenantAssistanceSettings::DEFAULTS,
        ]);
    }

    public function test_both_administrators_can_manage_only_authorized_company_settings(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        $values = array_replace(TenantAssistanceSettings::DEFAULTS, ['callout_fee' => 100, 'hourly_rate' => 80]);
        $platform = PlatformAccount::create([
            'name' => 'Piattaforma', 'email' => 'platform@example.test',
            'password' => 'PasswordTest!123', 'is_active' => true,
        ]);
        $platform->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));
        $this->actingAs($platform, 'platform')->get(route('platform.index'))->assertOk()
            ->assertSee('Impostazioni assistenza');
        $this->put(route('platform.tenants.assistance.update', $a), $values)
            ->assertRedirect(route('platform.index'));
        $this->assertDatabaseHas('tenant_assistance_settings', ['tenant_id' => $a->id, 'callout_fee' => 100]);
        $this->assertDatabaseHas('tenant_assistance_settings', ['tenant_id' => $b->id, 'callout_fee' => 40]);

        auth('platform')->logout();
        $admin = User::factory()->create(['tenant_id' => $b->id]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin, 'web')->get(route('company.assistance.edit'))->assertOk();
        $this->put(route('company.assistance.update'), array_replace($values, ['callout_fee' => 55]))
            ->assertRedirect(route('company.assistance.edit'));
        $this->assertDatabaseHas('tenant_assistance_settings', ['tenant_id' => $b->id, 'callout_fee' => 55]);
        $this->assertDatabaseHas('tenant_assistance_settings', ['tenant_id' => $a->id, 'callout_fee' => 100]);
        $this->put(route('company.assistance.update'), array_replace($values, ['hourly_rate' => -1]))
            ->assertSessionHasErrors('hourly_rate');
        $this->put(route('platform.tenants.assistance.update', $a), $values)->assertRedirect(route('login'));

        $user = User::factory()->create(['tenant_id' => $b->id]);
        $this->actingAs($user, 'web')->put(route('company.assistance.update'), $values)->assertForbidden();
    }

    public function test_ticket_invoicing_uses_its_own_company_tariffs(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        $a->assistanceSettings()->update(['callout_fee' => 100, 'hourly_rate' => 80]);
        $context = app(TenantContext::class);

        foreach ([[$a, 140.0], [$b, 60.0]] as [$tenant, $expected]) {
            $context->runForJob($tenant->id, function () use ($expected): void {
                $customer = Customer::factory()->create();
                $ticket = Ticket::create([
                    'customer_id' => $customer->id, 'title' => 'Assistenza',
                    'status' => 'closed', 'worked_minutes' => 60,
                ]);
                $invoice = app(TicketInvoicingService::class)->createDraftInvoiceFromTicket($ticket);
                $this->assertSame($expected, (float) $invoice->total);
            });
        }
    }

    public function test_notification_thresholds_are_isolated_by_company(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        $a->assistanceSettings()->update(['expiring_days_threshold' => 3, 'remaining_minutes_low_threshold' => 10]);

        foreach ([[$a, 0], [$b, 1]] as [$tenant, $expected]) {
            app(TenantContext::class)->runForJob($tenant->id, function () use ($expected): void {
                $customer = Customer::factory()->create(['email' => 'customer@example.test']);
                $plan = Subscription::create([
                    'name' => 'Assistenza', 'type' => 'hourly', 'monthly_hours' => 2,
                    'price' => 100, 'hourly_rate' => 50, 'duration_months' => 1, 'is_active' => true,
                ]);
                CustomerSubscription::create([
                    'customer_id' => $customer->id, 'subscription_id' => $plan->id,
                    'start_date' => now()->toDateString(), 'end_date' => now()->addDays(7)->toDateString(),
                    'monthly_hours' => 2, 'remaining_minutes' => 30, 'deferred_minutes' => 0,
                    'negative_minutes_limit' => 0, 'extra_billing_mode' => 'invoice_immediate',
                    'expiration_policy' => 'expire', 'status' => 'active',
                ]);
                $counts = app(AssistanceNotificationService::class)->notifySubscriptions(true);
                $this->assertSame($expected, $counts['low']);
                $this->assertSame($expected, $counts['expiring']);
            });
        }
    }

    public function test_notification_service_reports_mail_failures(): void
    {
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $tenant->assistanceSettings()->update(['remaining_minutes_low_threshold' => 0]);
        app(TenantContext::class)->runForJob($tenant->id, function (): void {
            $customer = Customer::factory()->create(['email' => 'customer@example.test']);
            $plan = Subscription::create([
                'name' => 'Assistenza', 'type' => 'hourly', 'monthly_hours' => 2,
                'price' => 100, 'hourly_rate' => 50, 'duration_months' => 1, 'is_active' => true,
            ]);
            CustomerSubscription::create([
                'customer_id' => $customer->id, 'subscription_id' => $plan->id,
                'start_date' => now()->toDateString(), 'end_date' => now()->addDay()->toDateString(),
                'monthly_hours' => 2, 'remaining_minutes' => 30, 'deferred_minutes' => 0,
                'negative_minutes_limit' => 0, 'extra_billing_mode' => 'invoice_immediate',
                'expiration_policy' => 'expire', 'status' => 'active',
            ]);
            Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Invio non riuscito.'));
            $this->mock(ReliableTenantMail::class)->shouldReceive('send')->once()
                ->andReturnUsing(fn ($kind, $id, $email, $send) => $send());

            $counts = app(AssistanceNotificationService::class)->notifySubscriptions();
            $this->assertSame(1, $counts['failed']);
        });
    }

    public function test_subscription_pages_display_company_thresholds(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $tenant->assistanceSettings()->update(['expiring_days_threshold' => 3, 'remaining_minutes_low_threshold' => 10]);
        [$customer, $subscription] = app(TenantContext::class)->runForJob($tenant->id, function (): array {
            $customer = Customer::factory()->create();
            $plan = Subscription::create([
                'name' => 'Assistenza', 'type' => 'hourly', 'monthly_hours' => 2,
                'price' => 100, 'hourly_rate' => 50, 'duration_months' => 1, 'is_active' => true,
            ]);
            $subscription = CustomerSubscription::create([
                'customer_id' => $customer->id, 'subscription_id' => $plan->id,
                'start_date' => now()->toDateString(), 'end_date' => now()->addDays(7)->toDateString(),
                'monthly_hours' => 2, 'remaining_minutes' => 30, 'deferred_minutes' => 0,
                'negative_minutes_limit' => 0, 'extra_billing_mode' => 'invoice_immediate',
                'expiration_policy' => 'expire', 'status' => 'active',
            ]);
            return [$customer, $subscription];
        });
        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin);

        foreach ([
            route('customer-subscriptions.index'),
            route('customer-subscriptions.show', $subscription),
            route('customers.show', $customer),
        ] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Minuti bassi')->assertDontSee('In scadenza');
        }
    }

    public function test_missing_company_settings_fail_explicitly(): void
    {
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $tenant->assistanceSettings()->delete();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Impostazioni assistenza aziendali non configurate.');
        app(TenantContext::class)->runForJob($tenant->id, fn () => TenantAssistanceSettings::current());
    }
}
