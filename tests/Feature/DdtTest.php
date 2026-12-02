<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\Ddt;
use App\Models\DdtItem;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;

class DdtTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $tenant = Tenant::create(['name' => 'Azienda DDT test', 'status' => Tenant::STATUS_ACTIVE]);
        $account = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($account);
        app(TenantContext::class)->resolveForGuard('web');
    }

    public function test_ddt_factory_creates_items()
    {
        $ddt = Ddt::factory()->create();

        DdtItem::factory(3)->create(['ddt_id' => $ddt->id]);

        $this->assertDatabaseHas('ddts', ['id' => $ddt->id]);
        $this->assertEquals(3, $ddt->items()->count());
    }
}
