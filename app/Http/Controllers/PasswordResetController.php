<?php

namespace App\Http\Controllers;

use App\Services\AccountIdentityResolver;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class PasswordResetController extends Controller
{
    private function passwordRule(): Password
    {
        return Password::min(10)
            ->mixedCase()
            ->numbers()
            ->symbols();
    }

    public function create()
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request, AccountIdentityResolver $accounts)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $identity = $accounts->findByEmail($validated['email']);
        if ($identity === null) {
            return back()->with('success', 'Se l\'email è valida, riceverai a breve un link per reimpostare la password.');
        }

        $status = PasswordBroker::broker($identity['broker'])->sendResetLink([
            'email' => $identity['account']->getEmailForPasswordReset(),
        ]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return back()->with('success', 'Se l\'email è valida, riceverai a breve un link per reimpostare la password.');
        }

        return back()->with('error', 'Impossibile inviare la mail di reset password.');
    }

    public function edit(Request $request, string $token)
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => $request->query('email'),
            'broker' => $request->query('broker', 'users'),
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'broker' => ['nullable', 'in:users,workers,agents,platform'],
            'password' => ['required', 'confirmed', $this->passwordRule()],
        ]);

        $broker = $validated['broker'] ?? 'users';

        $status = PasswordBroker::broker($broker)->reset(
            [
                'email' => $validated['email'],
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function ($user) use ($validated) {
                $user->forceFill([
                    'password' => $validated['password'],
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));
            }
        );

        if ($status === PasswordBroker::PASSWORD_RESET) {
            return redirect()->route('login')->with('success', 'Password aggiornata correttamente. Ora puoi accedere.');
        }

        return back()->with('error', 'Il link di reset non è valido o è scaduto.')
            ->withInput($request->only('email', 'broker'));
    }
}
