<?php

namespace Tests\Unit;

use App\Models\ProcessingType;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcessingTypeCrudTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $tenant = Tenant::create(['name' => 'Azienda processing test', 'status' => Tenant::STATUS_ACTIVE]);
        $account = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($account);
        app(TenantContext::class)->resolveForGuard('web');
    }

    public function test_can_create_update_and_delete_processing_type(): void
    {
        $processingType = ProcessingType::create([
            'name' => 'Taglio Laser',
            'code' => 'TAGLIO_LASER',
            'is_active' => true,
            'description' => 'Taglio su misura',
        ]);

        $this->assertDatabaseHas('processing_types', [
            'id' => $processingType->id,
            'name' => 'Taglio Laser',
            'code' => 'TAGLIO_LASER',
            'is_active' => 1,
        ]);

        $processingType->update([
            'name' => 'Taglio CNC',
            'is_active' => false,
        ]);

        $this->assertDatabaseHas('processing_types', [
            'id' => $processingType->id,
            'name' => 'Taglio CNC',
            'is_active' => 0,
        ]);

        $processingType->delete();

        $this->assertDatabaseMissing('processing_types', [
            'id' => $processingType->id,
        ]);
    }
}
