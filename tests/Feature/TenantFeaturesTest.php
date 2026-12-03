<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Models\Agent;
use App\Models\Customer;
use App\Models\Ddt;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\Ticket;
use App\Models\User;
use App\Models\Worker;
use App\Models\WorkOrder;
use App\Services\TenantContext;
use App\Services\TenantFeatures;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenantFeaturesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
    }

    public function test_tenants_have_independent_modules_and_can_reenable_them(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $a->featureSettings->update(['assistance' => true]);
        $b->featureSettings->update(['assistance' => false]);
        $adminRole = Role::findOrCreate('admin', 'web');
        $userA = User::factory()->create(['tenant_id' => $a->id]);
        $userB = User::factory()->create(['tenant_id' => $b->id]);
        $userA->assignRole($adminRole);
        $userB->assignRole($adminRole);

        $this->actingAs($userA)->get(route('tickets.index'))->assertOk();
        $this->actingAs($userB)->get(route('tickets.index'))->assertNotFound();
        $this->post(route('tickets.store'), [])->assertNotFound();
        $this->get(route('dashboard'))->assertOk()->assertDontSee(route('tickets.index'));
        $this->actingAs($userA)->get(route('tickets.index'))->assertOk();

        $b->featureSettings->update(['assistance' => true]);
        $this->actingAs($userB)->get(route('tickets.index'))->assertOk();
    }

    #[DataProvider('businessModules')]
    public function test_disabling_a_module_blocks_its_direct_routes(string $feature, string $route): void
    {
        $tenant = Tenant::create(['name' => 'Azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings->update([$feature => false]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($user)->get(route($route))->assertNotFound();

        $tenant->featureSettings->update([$feature => true]);
        config(["features.{$feature}" => false]);
        $this->get(route($route))->assertOk();
    }

    public function test_invoice_actions_respect_their_separate_feature_flags(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings->update(['ddt_from_invoice' => false, 'fatturapa_send' => false]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $invoice = app(TenantContext::class)->runForJob($tenant->id, fn () => Invoice::factory()->create());

        $this->actingAs($user)->post(route('invoices.ddts.store', $invoice))->assertNotFound();
        $this->post(route('fatturapa.send', $invoice))
            ->assertRedirect(route('invoices.show', $invoice))->assertSessionHas('warning');
        $this->assertDatabaseMissing('ddts', ['invoice_id' => $invoice->id]);

        $tenant->featureSettings->update(['ddt_from_invoice' => true]);
        $this->post(route('invoices.ddts.store', $invoice), [])->assertSessionHasErrors('shipping_address_id');
    }

    public function test_disabling_third_party_preserves_customer_settings_and_rejects_direct_changes(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings->update(['third_party' => false]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $customer = app(TenantContext::class)->runForJob(
            $tenant->id,
            fn () => Customer::factory()->create(['is_third_party_principal' => true]),
        );
        $data = [
            'company_name' => $customer->company_name,
            'customer_code' => $customer->customer_code,
            'email' => $customer->email,
            'status' => 'ACTIVE',
            'is_customer' => '1',
        ];

        $this->actingAs($user)->put(route('subjects.update', $customer), $data)
            ->assertRedirect(route('subjects.show', $customer))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('subjects', ['id' => $customer->id, 'is_third_party_principal' => true]);
        $this->put(route('subjects.update', $customer), $data + ['is_third_party_principal' => '0'])
            ->assertSessionHasErrors('is_third_party_principal');
        $this->assertDatabaseHas('subjects', ['id' => $customer->id, 'is_third_party_principal' => true]);
    }

    public function test_third_party_ddts_are_read_only_when_the_module_is_disabled(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings->update(['third_party' => true, 'workorder' => true]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $worker = new Worker(['name' => 'Operaio', 'email' => 'worker-ddt@example.test', 'password' => 'PasswordTest!123']);
        $worker->tenant()->associate($tenant);
        $worker->save();
        [$ddt, $workOrder] = app(TenantContext::class)->runForJob($tenant->id, function () use ($worker) {
            $ddt = Ddt::factory()->create(['ddt_type' => 'third_party_outbound']);
            $workOrder = WorkOrder::create(['work_orderable_type' => Ddt::class, 'work_orderable_id' => $ddt->id]);
            $workOrder->workers()->attach($worker->id);
            $ddt->update(['work_order_id' => $workOrder->id]);

            return [$ddt, $workOrder];
        });
        $tenant->featureSettings->update(['third_party' => false]);

        $this->actingAs($user)->get(route('ddts.show', $ddt))->assertOk()
            ->assertSee('sola lettura')->assertDontSee(route('ddts.edit', $ddt));
        $this->get(route('ddts.pdf', $ddt))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('ddts.edit', $ddt))->assertForbidden();
        $this->put(route('ddts.update', $ddt), [])->assertForbidden();
        $this->delete(route('ddts.destroy', $ddt))->assertForbidden();
        $this->put(route('ddts.signatures.update', $ddt), [])->assertForbidden();
        $this->post(route('ddts.send_pdf_email', $ddt))->assertForbidden();
        $this->get(route('ddts.work-order.edit', $ddt))->assertForbidden();
        $this->post(route('invoices.from_ddts'), ['ddt_ids' => [$ddt->id]])->assertForbidden();
        $this->assertDatabaseMissing('invoices', ['customer_id' => $ddt->customer_id]);
        $this->actingAs($worker, 'worker')->get(route('wo.work-orders.ddts.pdf', [$workOrder, $ddt]))->assertOk();
        $this->get(route('wo.work-orders.ddts.edit', [$workOrder, $ddt]))->assertForbidden();
        $this->put(route('wo.work-orders.ddts.update', [$workOrder, $ddt]), [])->assertForbidden();
        $this->delete(route('wo.work-orders.ddts.destroy', [$workOrder, $ddt]))->assertForbidden();
        $this->post(route('wo.work-orders.ddts.signature.store', [$workOrder, $ddt]), [])->assertForbidden();
        app(TenantContext::class)->runForJob($tenant->id, function () use ($ddt): void {
            $partial = Ddt::query()->select('id')->findOrFail($ddt->id);
            try {
                $partial->update(['ddt_type' => 'normal']);
                $this->fail('Il tipo di un DDT in sola lettura non deve essere modificato.');
            } catch (\Illuminate\Auth\Access\AuthorizationException) {
                $this->assertDatabaseHas('ddts', ['id' => $ddt->id, 'ddt_type' => 'third_party_outbound']);
            }

        });

        $tenant->featureSettings->update(['third_party' => true]);
        $this->actingAs($user)->get(route('ddts.edit', $ddt))->assertOk();
        app(TenantContext::class)->runForJob($tenant->id, fn () => Ddt::findOrFail($ddt->id)->update(['notes' => 'Modifica consentita']));
        $this->assertDatabaseHas('ddts', [
            'id' => $ddt->id, 'ddt_type' => 'third_party_outbound',
            'work_order_id' => $workOrder->id, 'notes' => 'Modifica consentita',
        ]);
    }

    public function test_inbound_ddt_records_the_principals_number_and_rejects_duplicates(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings->update(['third_party' => true]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        [$principal, $product] = app(TenantContext::class)->runForJob($tenant->id, fn () => [
            Customer::factory()->create(['is_third_party_principal' => true]),
            Product::factory()->create(),
        ]);
        $data = [
            'principal_customer_id' => $principal->id,
            'document_number' => 'A/123',
            'document_date' => '2026-02-01',
            'rows' => [['product_id' => $product->id, 'quantity' => 2]],
        ];

        $this->actingAs($user)->post(route('inbound-ddts.store'), $data)->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('inbound_ddts', [
            'tenant_id' => $tenant->id,
            'principal_customer_id' => $principal->id,
            'document_number' => 'A/123',
            'document_date' => '2026-02-01',
        ]);
        $this->post(route('inbound-ddts.store'), $data)->assertSessionHasErrors('document_number');
        $this->post(route('inbound-ddts.store'), array_diff_key($data, ['document_number' => true]))
            ->assertSessionHasErrors('document_number');
    }

    public static function businessModules(): array
    {
        return [
            'assistenza' => ['assistance', 'tickets.index'],
            'ordini lavoro' => ['workorder', 'work-orders.index'],
            'contabilità' => ['accounting', 'accounting.dashboard'],
            'conto terzi' => ['third_party', 'processing-types.index'],
            'agenti' => ['sales_agents', 'sales-cases.index'],
            'agenda' => ['agenda', 'agenda-items.index'],
        ];
    }

    public function test_ticket_work_orders_are_hidden_when_assistance_is_disabled(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings->update(['assistance' => true, 'workorder' => true]);
        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $worker = new Worker(['name' => 'Operaio', 'email' => 'worker-ticket@example.test', 'password' => 'PasswordTest!123']);
        $worker->tenant()->associate($tenant);
        $worker->save();
        $workOrder = app(TenantContext::class)->runForJob($tenant->id, function () use ($worker) {
            $ddt = Ddt::factory()->create();
            $ticket = Ticket::create(['customer_id' => $ddt->customer_id, 'title' => 'Ticket riservato', 'status' => 'open']);
            $workOrder = WorkOrder::create(['work_orderable_type' => Ticket::class, 'work_orderable_id' => $ticket->id]);
            $workOrder->workers()->attach($worker->id);

            return $workOrder;
        });

        $this->actingAs($admin)->get(route('work-orders.index'))->assertOk()->assertSee('Ticket riservato');
        $tenant->featureSettings->update(['assistance' => false]);
        $this->get(route('work-orders.index'))->assertOk()->assertDontSee('Ticket riservato');
        $this->get(route('work-orders.signature-image', $workOrder))->assertNotFound();
        $this->actingAs($worker, 'worker')->get(route('wo.work-orders.show', $workOrder))->assertNotFound();
        $this->assertDatabaseHas('work_orders', ['id' => $workOrder->id]);

        $tenant->featureSettings->update(['assistance' => true]);
        $this->get(route('wo.work-orders.show', $workOrder))->assertOk()->assertSee('Ticket riservato');
    }

    public function test_compiled_routes_still_check_features_per_tenant(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings->update(['assistance' => false]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $router = app('router');
        $router->setCompiledRoutes($router->getRoutes()->compile());

        $this->actingAs($user)->get(route('tickets.index'))->assertNotFound();
        $tenant->featureSettings->update(['assistance' => true]);
        $this->get(route('tickets.index'))->assertOk();
    }

    #[DataProvider('portals')]
    public function test_disabling_a_portal_blocks_existing_sessions_and_new_logins(
        string $model,
        string $guard,
        string $feature,
        string $route,
    ): void {
        $tenant = Tenant::create(['name' => 'Azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings->update([$feature => true]);
        $account = new $model([
            'name' => 'Account', 'email' => "{$guard}@example.test",
            'password' => 'PasswordTest!123', 'is_active' => true,
        ]);
        $account->tenant()->associate($tenant);
        $account->save();
        $this->actingAs($account, $guard)->get(route($route))->assertRedirect();

        $tenant->featureSettings->update([$feature => false]);
        $this->get(route($route))->assertNotFound();
        auth()->guard($guard)->logout();
        auth()->shouldUse('web');
        $this->post(route('login'), ['email' => $account->email, 'password' => 'PasswordTest!123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest($guard);
    }

    public static function portals(): array
    {
        return [
            'operaio' => [Worker::class, 'worker', 'workorder', 'wo.home'],
            'agente' => [Agent::class, 'agent', 'sales_agents', 'sa.home'],
        ];
    }

    public function test_a_tenant_without_feature_settings_is_rejected(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings()->delete();

        $this->expectException(\LogicException::class);
        app(TenantFeatures::class)->enabled('agenda', $tenant);
    }
}
