<?php

namespace App\Jobs\Middleware;

use App\Models\Tenant;
use App\Services\HeldTenantJobs;
use App\Services\TenantContext;
use App\Services\TenantFeatures;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Queue\Jobs\DatabaseJob;

class RequireTenantContext
{
    public function __construct(private int $tenantId, private ?string $feature = null)
    {
    }

    public function handle(object $job, Closure $next): mixed
    {
        $tenant = Tenant::query()->find($this->tenantId);
        if (!$tenant) {
            throw new AuthorizationException('Azienda del job inesistente.');
        }
        if ($tenant->status !== Tenant::STATUS_ACTIVE
            || ($this->feature !== null && !app(TenantFeatures::class)->enabled($this->feature, $tenant))) {
            if (!isset($job->job) || !$job->job instanceof DatabaseJob) {
                throw new AuthorizationException('Il lavoro aziendale non può essere sospeso fuori dalla coda database.');
            }
            app(HeldTenantJobs::class)->park($job->job, $this->tenantId, $this->feature);

            return null;
        }

        $context = app(TenantContext::class);
        if ($context->isResolved()) {
            $context->assertTenant($this->tenantId);
            return $next($job);
        }

        return $context->runForJob(
            $this->tenantId,
            fn () => $next($job),
        );
    }
}
