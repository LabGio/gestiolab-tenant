<?php

namespace Tests;

use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use App\Services\TenantFeatures;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Legacy tests create tenants directly instead of through the platform form.
        Tenant::created(function (Tenant $tenant): void {
            $enabled = array_keys(array_filter(config('features')));
            $tenant->featureSettings()->create(app(TenantFeatures::class)->values($enabled));
            $tenant->documentNumbering()->create([
                'start_year' => now()->year,
                ...array_fill_keys(array_keys(\App\Models\TenantDocumentNumbering::STARTS), 1),
            ]);
            $tenant->assistanceSettings()->create(\App\Models\TenantAssistanceSettings::DEFAULTS);
            $tenant->fatturapaSettings()->create(\App\Models\TenantFatturapaSettings::DEFAULTS);
        });
    }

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
