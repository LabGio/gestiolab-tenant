<?php

namespace App\Http\Controllers;

use App\Models\Worker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class WorkerAuthController extends Controller
{
    public function showLogin()
    {
        return view('wo.auth.login');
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

        if (Auth::guard('worker')->attempt($attempt, $request->boolean('remember'))) {
            $request->session()->regenerate();

            /** @var Worker $worker */
            $worker = Auth::guard('worker')->user();
            if ($worker) {
                $worker->forceFill(['last_login_at' => now()])->saveQuietly();
            }

            return redirect()->intended(route('wo.work-orders.index'));
        }

        return back()->withErrors([
            'email' => 'Le credenziali non sono valide.',
        ])->withInput($request->only('email'));
    }

    public function logout(Request $request)
    {
        Auth::guard('worker')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('wo.login')->with('success', 'Sei stato disconnesso.');
    }
}
