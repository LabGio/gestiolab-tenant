<?php

namespace App\Http\Middleware;

use App\Services\TenantFeatures;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTenantFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(app(TenantFeatures::class)->enabled($feature), 404);

        return $next($request);
    }
}
