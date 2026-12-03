<?php

namespace App\Http\Middleware;

use App\Support\TenantTransitionLock;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockBusinessDuringTransition
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->is('up', 'login', 'wo/login', 'sa/login', 'company-logo/*')) {
            return $next($request);
        }

        if ($request->isMethod('POST') && $request->is('logout', 'wo/logout', 'sa/logout', 'platform/logout')) {
            return $next($request);
        }

        abort(503, TenantTransitionLock::MESSAGE);
    }
}
