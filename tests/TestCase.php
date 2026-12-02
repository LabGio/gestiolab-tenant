<?php

namespace Tests;

use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUpTenantContext(): void
    {
        $tenant = Tenant::create([
            'name' => 'Azienda test',
            'status' => Tenant::STATUS_ACTIVE,
        ]);
        $account = User::factory()->create(['tenant_id' => $tenant->id]);

        $this->actingAs($account);
        app(TenantContext::class)->resolveForGuard('web');
    }
}
