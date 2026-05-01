<?php

namespace App\Http\Controllers;

use App\Models\Worker;
use App\Services\AgendaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class WorkerAuthController extends Controller
{
    public function showLogin()
    {
        return view('wo.auth.login');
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

        if (Auth::guard('worker')->attempt($attempt, $request->boolean('remember'))) {
            $request->session()->regenerate();

            /** @var Worker $worker */
            $worker = Auth::guard('worker')->user();
            if ($worker) {
                $worker->forceFill(['last_login_at' => now()])->saveQuietly();
            }

            $redirect = redirect()->intended(route(config('features.agenda') ? 'wo.agenda.index' : 'wo.work-orders.index'));
            $message = $worker ? $agendaService->buildLoginAlertForWorker($worker) : null;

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
        Auth::guard('worker')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('wo.login')->with('success', 'Sei stato disconnesso.');
    }
}
