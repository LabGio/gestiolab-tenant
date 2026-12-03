<?php

namespace App\Http\Middleware;

use App\Services\TenantContext;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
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

            if ($guard === 'web') {
                $account = Auth::guard('web')->user();
                if (!$account instanceof User) {
                    throw new AuthorizationException('Account non autorizzato.');
                }

                $roles = $account->roles()->get();
                if ($roles->count() !== 1 || $roles->first()->guard_name !== 'web') {
                    throw new AuthorizationException('Il ruolo dell’account non è valido.');
                }
                $account->setRelation('roles', $roles);
            }

            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
