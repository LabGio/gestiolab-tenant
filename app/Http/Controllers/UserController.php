<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Tenant;
use App\Models\Agent;
use App\Models\Worker;
use App\Services\TenantContext;
use App\Support\PolymorphicDeleteConstraint;
use App\Support\AccountEmailValidation;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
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
        $roleNames = Role::query()->where('guard_name', 'web')->pluck('name');
        $allowedRoles = $roleNames->map(fn (string $role): string => 'web:'.$role)
            ->merge($roleNames->reject(fn (string $role): bool => in_array($role, ['worker', 'agent'], true)))
            ->all();
        if (app(\App\Services\TenantFeatures::class)->enabled('workorder')) {
            $allowedRoles[] = 'worker';
        }
        if (app(\App\Services\TenantFeatures::class)->enabled('sales_agents')) {
            $allowedRoles[] = 'agent';
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('account_email_registry', 'email')],
            'role' => ['required', 'string', Rule::in($allowedRoles)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $temporaryPassword = Str::random(32);

        [$account, $broker] = AccountEmailValidation::run(fn () => DB::transaction(function () use ($validated, $temporaryPassword): array {
            $role = $validated['role'];
            $model = match ($role) {
                'worker' => Worker::class,
                'agent' => Agent::class,
                default => User::class,
            };
            $account = new $model([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $temporaryPassword,
                'is_active' => $validated['is_active'] ?? true,
            ]);
            $account->tenant()->associate(app(TenantContext::class)->current());
            $account->save();
            if ($account instanceof User) {
                $account->syncRoles([str_starts_with($role, 'web:') ? substr($role, 4) : $role]);
            }

            return [$account, match ($model) {
                Worker::class => 'workers',
                Agent::class => 'agents',
                default => 'users',
            }];
        }));

        $status = PasswordBroker::broker($broker)->sendResetLink(['email' => $account->email]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return redirect()
                ->route('users.index')
                ->with('success', 'Account creato correttamente. Email di reset password inviata.');
        }

        return redirect()
            ->route('users.index')
            ->with('warning', 'Account creato correttamente, ma non è stato possibile inviare la mail di reset password.');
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
            'email' => ['required', 'email', 'max:255', Rule::unique('account_email_registry', 'email')->ignore($user->normalized_account_email, 'email')],
            'password' => ['nullable', 'confirmed', $this->passwordRule()],
            'role' => ['required', 'string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        AccountEmailValidation::run(fn () => DB::transaction(function () use ($user, $validated): void {
            Tenant::query()->whereKey(app(TenantContext::class)->current()->getKey())->lockForUpdate()->firstOrFail();
            $user->refresh();

            $isActive = $validated['is_active'] ?? $user->is_active;
            if ($user->is_active && $user->hasRole('admin')
                && ($validated['role'] !== 'admin' || !$isActive)
                && User::role('admin')->forCurrentTenant()->where('is_active', true)->count() <= 1) {
                throw ValidationException::withMessages(['role' => 'Non puoi disattivare o rimuovere il ruolo dell’ultimo admin attivo.']);
            }

            $user->name = $validated['name'];
            $user->email = $validated['email'];
            $user->is_active = $isActive;

            if (!empty($validated['password'])) {
                $user->password = $validated['password'];
            }

            $user->save();
            $user->syncRoles([$validated['role']]);
        }));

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

        try {
            $deleted = DB::transaction(function () use ($user): bool {
                Tenant::query()->whereKey(app(TenantContext::class)->current()->getKey())->lockForUpdate()->firstOrFail();
                $user->refresh();

                if ($user->is_active && $user->hasRole('admin')
                    && User::role('admin')->forCurrentTenant()->where('is_active', true)->count() <= 1) {
                    return false;
                }

                if (!$user->delete()) {
                    throw new \RuntimeException('Impossibile eliminare l’account.');
                }

                return true;
            });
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

        if (!$deleted) {
            return back()->with('error', 'Non puoi eliminare l\'ultimo admin.');
        }

        return redirect()->route('users.index')->with('success', 'Utente eliminato correttamente.');
    }
}
