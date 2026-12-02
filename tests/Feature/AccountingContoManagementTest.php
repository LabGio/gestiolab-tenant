<?php

namespace Tests\Feature;

use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SmallBusinessChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\LegacyBusinessTestCase as TestCase;

class AccountingContoManagementTest extends TestCase
{
    use RefreshDatabase;

    protected int $tenantId;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->seed(RolesAndPermissionsSeeder::class);

        $tenant = Tenant::create(['name' => 'Azienda contabile test', 'status' => Tenant::STATUS_ACTIVE]);
        $this->tenantId = $tenant->id;
        $probe = User::factory()->create(['tenant_id' => $tenant->id]);
        app(TenantContext::class)->clear();
        $this->actingAs($probe);
        app(TenantContext::class)->resolveForGuard('web');

        CompanySetting::factory()->create([
            'tenant_id' => $tenant->id,
            'company_name' => 'Azienda Test',
            'is_active' => true,
        ]);

        $this->seed(SmallBusinessChartOfAccountsSeeder::class);
    }

    public function test_admin_can_create_a_new_sottoconto_with_composed_code(): void
    {
        $admin = $this->createAdminUser();
        $mastro = Conto::query()->where('code', '03')->firstOrFail();
        $contoPadre = Conto::query()->where('code', '03002')->firstOrFail();

        $response = $this->actingAs($admin)->post(route('accounting.conti.store'), [
            'mastro_id' => $mastro->id,
            'conto_parent_id' => $contoPadre->id,
            'sottoconto_code' => '00003',
            'name' => 'Software in abbonamento',
            'description' => 'Canoni SaaS e licenze cloud',
            'type' => 'expense',
            'default_codice_iva_id' => null,
            'system_key' => '',
            'deducibilita_percentuale' => '100.00',
            'is_active' => '1',
        ]);

        $response->assertRedirect(route('accounting.piano-dei-conti.index'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('conti', [
            'code' => '0300200003',
            'parent_id' => $contoPadre->id,
            'name' => 'Software in abbonamento',
            'level' => 3,
            'type' => 'expense',
            'deducibilita_percentuale' => 100.00,
            'is_postable' => 1,
        ]);
    }

    public function test_store_rejects_duplicate_composed_code_inside_same_parent(): void
    {
        $admin = $this->createAdminUser();
        $mastro = Conto::query()->where('code', '03')->firstOrFail();
        $contoPadre = Conto::query()->where('code', '03002')->firstOrFail();

        $response = $this->from(route('accounting.conti.create'))
            ->actingAs($admin)
            ->post(route('accounting.conti.store'), [
                'mastro_id' => $mastro->id,
                'conto_parent_id' => $contoPadre->id,
                'sottoconto_code' => '00001',
                'name' => 'Duplicato consulenze',
                'description' => 'Tentativo duplicato',
                'type' => 'expense',
                'default_codice_iva_id' => null,
                'system_key' => '',
                'deducibilita_percentuale' => '100.00',
                'is_active' => '1',
            ]);

        $response->assertRedirect(route('accounting.conti.create'));
        $response->assertSessionHasErrors('sottoconto_code');
    }

    public function test_children_endpoint_returns_only_second_level_accounts_for_selected_mastro(): void
    {
        $admin = $this->createAdminUser();
        $mastro = Conto::query()->where('code', '04')->firstOrFail();

        $response = $this->actingAs($admin)
            ->getJson(route('accounting.conti.children', $mastro));

        $response->assertOk();
        $response->assertJsonCount(2, 'data');
        $response->assertJsonFragment([
            'code' => '04001',
            'name' => 'Vendite Italia',
        ]);
        $response->assertJsonFragment([
            'code' => '04002',
            'name' => 'Vendite agevolate ed estero',
        ]);
    }

    private function createAdminUser(): User
    {
        $user = User::factory()->create(['tenant_id' => $this->tenantId]);
        $user->assignRole('admin');

        return $user;
    }
}
