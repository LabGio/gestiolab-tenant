<?php

namespace App\Http\Controllers;

use App\Services\AgendaService;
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
    public function login(Request $request, AgendaService $agendaService)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $request->session()->regenerate();

            $redirect = redirect()->intended(route('dashboard'));
            $message = $agendaService->buildLoginAlertForAdmin($request->user());

            if ($message) {
                $redirect->with('warning', $message);
            }

            return $redirect;
        }

        return back()->withErrors([
            'email' => 'Le credenziali non sono valide.',
        ])->withInput($request->only('email'));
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
