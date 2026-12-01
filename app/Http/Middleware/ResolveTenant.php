<?php

namespace App\Http\Middleware;

use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use LogicException;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function __construct(private TenantContext $context)
    {
    }

    public function handle(Request $request, Closure $next, string $guard, string $mode = 'required'): Response
    {
        try {
            if (!in_array($mode, ['required', 'allow-guest'], true)) {
                throw new LogicException('Modalità del contesto aziendale non valida.');
            }

            if ($mode === 'allow-guest' && Auth::guard($guard)->guest()) {
                return $next($request);
            }

            $this->context->resolveForGuard($guard);

            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
