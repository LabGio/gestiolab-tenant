<?php

namespace App\Jobs\Middleware;

use App\Services\TenantContext;
use Closure;

class RequireTenantContext
{
    public function __construct(private int $tenantId)
    {
    }

    public function handle(object $job, Closure $next): mixed
    {
        return app(TenantContext::class)->runForJob(
            $this->tenantId,
            fn () => $next($job),
        );
    }
}
