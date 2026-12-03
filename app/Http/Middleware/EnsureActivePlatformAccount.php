<?php

namespace App\Http\Middleware;

use App\Models\PlatformAccount;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActivePlatformAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = Auth::guard('platform')->id();
        $account = $id === null ? null : PlatformAccount::query()->with('roles')->find($id);

        abort_unless(
            $account && $account->is_active && $account->roles->count() === 1
                && $account->roles->first()->name === PlatformAccount::ROLE_ADMIN
                && $account->roles->first()->guard_name === 'platform',
            403,
        );

        return $next($request);
    }
}
