<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\PlatformAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Services\AccountIdentityResolver;
use App\Services\AgendaService;
use App\Services\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    /** Show login form */
    public function showLoginForm()
    {
        return view('auth.login');
    }

    /** Handle login */
    public function login(Request $request, AgendaService $agendaService, AccountIdentityResolver $accounts, TenantContext $context)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $identity = $accounts->findByEmail($credentials['email']);
        if ($identity && $this->canLogin($identity['account'])
            && Auth::guard($identity['guard'])->attempt([
                'email' => $identity['account']->email,
                'password' => $credentials['password'],
                'is_active' => true,
            ], $request->boolean('remember'))) {
            $guard = $identity['guard'];
            foreach (['web', 'worker', 'agent', 'platform'] as $otherGuard) {
                if ($otherGuard !== $guard && Auth::guard($otherGuard)->check()) {
                    Auth::guard($otherGuard)->logout();
                }
            }
            $request->session()->regenerate();
            $request->session()->forget('url.intended');

            if ($guard === 'platform') {
                return redirect()->route('platform.index');
            }

            try {
                $context->resolveForGuard($guard);
                $account = Auth::guard($guard)->user();

                if ($account instanceof Worker || $account instanceof Agent) {
                    $account->forceFill(['last_login_at' => now()])->saveQuietly();
                }

                $message = match (true) {
                    $account instanceof User => $agendaService->buildLoginAlertForAdmin($account),
                    $account instanceof Worker => $agendaService->buildLoginAlertForWorker($account),
                    $account instanceof Agent => $agendaService->buildLoginAlertForAgent($account),
                    default => throw new \LogicException('Account autenticato non valido.'),
                };
            } catch (AuthorizationException) {
                Auth::guard($guard)->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors(['email' => 'Le credenziali non sono valide.'])->withInput($request->only('email'));
            } finally {
                $context->clear();
            }

            $route = match ($guard) {
                'web' => 'dashboard',
                'worker' => config('features.agenda') ? 'wo.agenda.index' : 'wo.work-orders.index',
                'agent' => config('features.agenda') ? 'sa.agenda.index' : 'sa.sales-cases.index',
            };
            $redirect = redirect()->route($route);

            return $message ? $redirect->with('warning', $message) : $redirect;
        }

        return back()->withErrors([
            'email' => 'Le credenziali non sono valide.',
        ])->withInput($request->only('email'));
    }

    private function canLogin(User|Worker|Agent|PlatformAccount $account): bool
    {
        if (!$account->is_active) {
            return false;
        }

        if ($account instanceof PlatformAccount) {
            $roles = $account->roles()->get();

            return $roles->count() === 1
                && $roles->first()->name === PlatformAccount::ROLE_ADMIN
                && $roles->first()->guard_name === 'platform';
        }

        if ($account instanceof User) {
            $roles = $account->roles()->get();
            if ($roles->count() !== 1 || $roles->first()->guard_name !== 'web') {
                return false;
            }
        }

        if (($account instanceof Worker && !config('features.workorder'))
            || ($account instanceof Agent && !config('features.sales_agents'))) {
            return false;
        }

        return $account->tenant_id !== null
            && $account->tenant()->where('status', Tenant::STATUS_ACTIVE)->exists();
    }

    /** Handle logout */
    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Sei stato disconnesso.');
    }
}
