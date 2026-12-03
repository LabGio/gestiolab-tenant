<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Models\Customer;
use App\Models\CustomerSubscription;
use App\Models\PlatformAccount;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\TenantAssistanceSettings;
use App\Models\Ticket;
use App\Models\User;
use App\Services\TenantContext;
use App\Services\AssistanceNotificationService;
use App\Services\TicketInvoicingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenantAssistanceSettingsTest extends TestCase
{
    use RefreshDatabase;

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
