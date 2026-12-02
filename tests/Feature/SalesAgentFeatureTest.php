<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesCase;
use App\Models\User;
use App\Notifications\AgentResetPassword;
use App\Services\TenantContext;
use Database\Factories\ProductCategoryFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\LegacyBusinessTestCase as TestCase;

class SalesAgentFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function test_admin_can_create_an_agent_and_send_reset_password(): void
    {
        Notification::fake();

        $admin = $this->createAdminUser();

        $response = $this->actingAs($admin)->post(route('agents.store'), [
            'name' => 'Agente Test',
            'email' => 'agente@example.test',
            'phone' => '123456789',
            'notes' => 'Nuovo agente commerciale',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('agents.index'));
        $response->assertSessionHas('success');

        $agent = Agent::query()->where('email', 'agente@example.test')->firstOrFail();

        $this->assertSame('Agente Test', $agent->name);
        $this->assertTrue($agent->is_active);
        $this->assertSame(app(TenantContext::class)->current()->id, $agent->tenant_id);
        Notification::assertSentTo($agent, AgentResetPassword::class);
    }

    public function test_admin_can_create_sales_case_assigned_to_agent(): void
    {
        $admin = $this->createAdminUser();
        $agent = $this->createAgent();
        $customer = Customer::factory()->create();
        ProductCategoryFactory::new()->create();
        $product = Product::factory()->create();

        $response = $this->actingAs($admin)->post(route('sales-cases.store'), [
            'customer_id' => $customer->id,
            'agent_id' => $agent->id,
            'product_id' => $product->id,
            'title' => 'Proposta rinnovo contratto',
            'description' => 'Pratica commerciale assegnata all\'agente',
            'internal_notes' => 'Cliente prioritario',
            'agent_notes' => null,
            'status' => SalesCase::STATUS_PENDING,
            'priority' => 'alta',
            'result_reason' => null,
            'expected_value' => '2490.50',
        ]);

        $response->assertRedirect(route('sales-cases.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('sales_cases', [
            'customer_id' => $customer->id,
            'agent_id' => $agent->id,
            'product_id' => $product->id,
            'title' => 'Proposta rinnovo contratto',
            'status' => SalesCase::STATUS_PENDING,
            'priority' => 'alta',
        ]);
    }

    public function test_assigned_agent_can_accept_and_mark_sales_case_as_won(): void
    {
        $agent = $this->createAgent('assegnato@example.test', 'Agente Assegnato');
        $customer = Customer::factory()->create();
        $salesCase = SalesCase::query()->create([
            'customer_id' => $customer->id,
            'agent_id' => $agent->id,
            'title' => 'Vendita consulenza annuale',
            'status' => SalesCase::STATUS_PENDING,
            'priority' => 'media',
        ]);

        $this->actingAs($agent, 'agent')
            ->post(route('sa.sales-cases.accept', $salesCase))
            ->assertRedirect(route('sa.sales-cases.show', $salesCase))
            ->assertSessionHas('success');

        $salesCase->refresh();
        $this->assertSame(SalesCase::STATUS_ACCEPTED, $salesCase->status);
        $this->assertNotNull($salesCase->accepted_at);

        $this->actingAs($agent, 'agent')
            ->patch(route('sa.sales-cases.update', $salesCase), [
                'status' => SalesCase::STATUS_WON,
                'agent_notes' => 'Cliente interessato, trattativa chiusa.',
                'result_reason' => 'Vendita conclusa con esito positivo',
            ])
            ->assertRedirect(route('sa.sales-cases.show', $salesCase))
            ->assertSessionHas('success');

        $salesCase->refresh();

        $this->assertSame(SalesCase::STATUS_WON, $salesCase->status);
        $this->assertSame('Cliente interessato, trattativa chiusa.', $salesCase->agent_notes);
        $this->assertSame('Vendita conclusa con esito positivo', $salesCase->result_reason);
        $this->assertNotNull($salesCase->closed_at);
        $this->assertNotNull($salesCase->last_outcome_at);
    }

    private function createAdminUser(): User
    {
        $admin = User::factory()->create(['tenant_id' => app(TenantContext::class)->current()->id]);

        Role::findOrCreate('admin');
        $admin->assignRole('admin');

        return $admin;
    }

    private function createAgent(string $email = 'agent@example.test', string $name = 'Agente Test'): Agent
    {
        $agent = new Agent([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('Password!123'),
            'is_active' => true,
        ]);
        $agent->tenant()->associate(app(TenantContext::class)->current());
        $agent->save();

        return $agent;
    }
}
