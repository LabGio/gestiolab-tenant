<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Services\AgendaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AgentAuthController extends Controller
{
    public function showLogin()
    {
        return view('sa.auth.login');
    }

    public function login(Request $request, AgendaService $agendaService)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $attempt = [
            'email' => $credentials['email'],
            'password' => $credentials['password'],
            'is_active' => 1,
        ];

        if (Auth::guard('agent')->attempt($attempt, $request->boolean('remember'))) {
            $request->session()->regenerate();

            /** @var Agent|null $agent */
            $agent = Auth::guard('agent')->user();
            if ($agent) {
                $agent->forceFill(['last_login_at' => now()])->saveQuietly();
            }

            $redirect = redirect()->intended(route(config('features.agenda') ? 'sa.agenda.index' : 'sa.sales-cases.index'));
            $message = $agent ? $agendaService->buildLoginAlertForAgent($agent) : null;

            if ($message) {
                $redirect->with('warning', $message);
            }

            return $redirect;
        }

        return back()->withErrors([
            'email' => 'Le credenziali non sono valide.',
        ])->withInput($request->only('email'));
    }

    public function logout(Request $request)
    {
        Auth::guard('agent')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('sa.login')->with('success', 'Sei stato disconnesso.');
    }
}
