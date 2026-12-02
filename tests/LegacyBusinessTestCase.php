<?php

namespace Tests;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Http\Middleware\ResolveTenant;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;

abstract class LegacyBusinessTestCase extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([BlockBusinessDuringTransition::class, ResolveTenant::class]);

        $tenant = Tenant::create([
            'name' => 'Azienda test legacy',
            'status' => Tenant::STATUS_ACTIVE,
        ]);
        $account = User::factory()->create(['tenant_id' => $tenant->id]);
        $this->actingAs($account);
        app(TenantContext::class)->resolveForGuard('web');
    }
}
