<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TenantContext;
use App\Support\PolymorphicDeleteConstraint;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    private function passwordRule(): Password
    {
        return Password::min(10)
            ->mixedCase()
            ->numbers()
            ->symbols();
    }

    public function index()
    {
        $users = User::query()->forCurrentTenant()
            ->with('roles')
            ->orderBy('name')
            ->paginate(20);

        return view('users.index', compact('users'));
    }

    public function create()
    {
        $roles = Role::query()->where('guard_name', 'web')->orderBy('name')->get();

        return view('users.create', compact('roles'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'role' => ['nullable', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ]);

        // Generate a random temporary password and immediately send a reset link.
        // The password cast on the User model will hash it automatically.
        $temporaryPassword = Str::random(32);

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $temporaryPassword,
        ]);
        $user->tenant()->associate(app(TenantContext::class)->current());
        $user->save();

        if (!empty($validated['role'])) {
            $user->syncRoles([$validated['role']]);
        }

        $status = PasswordBroker::sendResetLink(['email' => $user->email]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return redirect()
                ->route('users.index')
                ->with('success', 'Utente creato correttamente. Email di reset password inviata.');
        }

        return redirect()
            ->route('users.index')
            ->with('warning', 'Utente creato correttamente, ma non è stato possibile inviare la mail di reset password.');
    }

    public function edit(User $user)
    {
        $roles = Role::query()->where('guard_name', 'web')->orderBy('name')->get();

        return view('users.edit', compact('user', 'roles'));
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'confirmed', $this->passwordRule()],
            'role' => ['nullable', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ]);

        $user->name = $validated['name'];
        $user->email = $validated['email'];

        if (!empty($validated['password'])) {
            $user->password = $validated['password'];
        }

        $user->save();

        if (array_key_exists('role', $validated)) {
            $user->syncRoles(!empty($validated['role']) ? [$validated['role']] : []);
        }

        return redirect()->route('users.index')->with('success', 'Utente aggiornato correttamente.');
    }

    public function sendPasswordReset(User $user)
    {
        $status = PasswordBroker::sendResetLink(['email' => $user->email]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return back()->with('success', 'Email di reset password inviata.');
        }

        return back()->with('error', 'Impossibile inviare la mail di reset password.');
    }

    public function destroy(Request $request, User $user)
    {
        if ($request->user()->id === $user->id) {
            return back()->with('error', 'Non puoi eliminare il tuo utente.');
        }

        if ($user->hasRole('admin')) {
            $adminCount = User::role('admin')->forCurrentTenant()->count();
            if ($adminCount <= 1) {
                return back()->with('error', 'Non puoi eliminare l\'ultimo admin.');
            }
        }

        try {
            $user->delete();
        } catch (QueryException $exception) {
            $subjectCreatorConstraint = ($exception->errorInfo[1] ?? null) === 1451
                && str_contains($exception->errorInfo[2] ?? '', '`tenant_fk_subject_created_by`');
            if (!$subjectCreatorConstraint && !PolymorphicDeleteConstraint::matches($exception, [
                'work_orders.closed_by.user', 'work_orders.reopened_by.user',
                'agenda_items.created_by.user', 'agenda_items.updated_by.user',
            ])) {
                throw $exception;
            }

            return back()->with('error', $subjectCreatorConstraint
                ? 'Utente collegato a un’anagrafica: eliminazione non consentita.'
                : 'Utente collegato a eventi agenda o WorkOrder: eliminazione non consentita.');
        }

        return redirect()->route('users.index')->with('success', 'Utente eliminato correttamente.');
    }
}
