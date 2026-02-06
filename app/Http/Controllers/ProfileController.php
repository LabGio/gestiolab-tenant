<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    private function passwordRule(): Password
    {
        return Password::min(10)
            ->mixedCase()
            ->numbers()
            ->symbols();
    }

    public function show()
    {
        return view('profile');
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],

            // Password change is optional; if provided, require current password and confirmation.
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'confirmed', $this->passwordRule()],
        ]);

        $user = $request->user();
        $user->name = $validated['name'];

        if (!empty($validated['password'])) {
            // User model casts password to 'hashed', so this will be hashed automatically.
            $user->password = $validated['password'];
        }

        $user->save();

        return redirect()->route('profile')->with('success', 'Profilo aggiornato correttamente.');
    }
}
