<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AgentAuthController extends Controller
{
    public function showLogin()
    {
        return view('sa.auth.login');
    }

    public function login(Request $request)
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

            return redirect()->intended(route('sa.sales-cases.index'));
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
