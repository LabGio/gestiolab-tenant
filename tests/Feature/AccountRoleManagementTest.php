<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Models\Agent;
use App\Notifications\AgentResetPassword;
use App\Notifications\WorkerResetPassword;
use App\Support\AccountEmailValidation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccountRoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $this->tenant = Tenant::create(['name' => 'Azienda test', 'status' => Tenant::STATUS_ACTIVE]);
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('user', 'web');
        $this->admin = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $this->admin->assignRole('admin');
        $this->actingAs($this->admin);
        Notification::fake();
    }

    public function test_a_new_business_user_requires_one_role(): void
    {
        $this->post(route('users.store'), [
            'name' => 'Nuovo utente',
            'email' => 'nuovo@example.test',
        ])->assertSessionHasErrors('role');

        $this->assertDatabaseMissing('users', ['email' => 'nuovo@example.test']);
        $this->post(route('users.store'), [
            'name' => 'Nuovo utente',
            'email' => 'nuovo@example.test',
            'role' => 'user',
        ])->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

        $user = User::where('email', 'nuovo@example.test')->sole();
        $this->assertSame(['user'], $user->getRoleNames()->all());
        $this->assertSame($this->tenant->id, $user->tenant_id);
    }

    public function test_account_email_validation_checks_other_account_types(): void
    {
        $worker = new Worker([
            'name' => 'Operaio',
            'email' => 'operaio@example.test',
            'password' => 'password-di-prova',
        ]);
        $worker->tenant()->associate($this->tenant);
        $worker->save();

        $this->post(route('users.store'), [
            'name' => 'Nuovo utente',
            'email' => 'operaio@example.test',
            'role' => 'user',
        ])->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'operaio@example.test']);
    }

    public function test_business_admin_cannot_manage_another_tenants_accounts(): void
    {
        $other = Tenant::create(['name' => 'Altra azienda', 'status' => Tenant::STATUS_ACTIVE]);
        $foreignUser = User::factory()->create(['tenant_id' => $other->id]);
        $foreignUser->assignRole('user');
        $foreignWorker = new Worker(['name' => 'Operaio esterno', 'email' => 'esterno-worker@example.test', 'password' => 'PasswordTest!123']);
        $foreignWorker->tenant()->associate($other);
        $foreignWorker->save();
        $foreignAgent = new Agent(['name' => 'Agente esterno', 'email' => 'esterno-agent@example.test', 'password' => 'PasswordTest!123']);
        $foreignAgent->tenant()->associate($other);
        $foreignAgent->save();

        foreach (['users' => $foreignUser, 'workers' => $foreignWorker, 'agents' => $foreignAgent] as $route => $account) {
            $this->get(route("{$route}.edit", $account))->assertNotFound();
            $this->put(route("{$route}.update", $account), ['name' => 'Modificato'])->assertNotFound();
            $this->delete(route("{$route}.destroy", $account))->assertNotFound();
            $this->post(route("{$route}.send_password_reset", $account))->assertNotFound();
            $this->assertDatabaseHas($account->getTable(), ['id' => $account->id, 'name' => $account->name]);
        }

        Notification::assertNothingSent();
    }

    public function test_the_last_business_administrator_cannot_be_demoted(): void
    {
        $this->put(route('users.update', $this->admin), [
            'name' => $this->admin->name,
            'email' => $this->admin->email,
            'role' => 'user',
        ])->assertSessionHasErrors('role');

        $this->assertTrue($this->admin->fresh()->hasRole('admin'));
    }

    public function test_a_demoted_admin_session_cannot_demote_the_remaining_admin(): void
    {
        $otherAdmin = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $otherAdmin->assignRole('admin');
        $this->actingAs($otherAdmin)->get(route('users.index'))->assertOk();

        $this->actingAs($this->admin)->put(route('users.update', $otherAdmin), [
            'name' => $otherAdmin->name,
            'email' => $otherAdmin->email,
            'role' => 'user',
        ])->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

        $this->actingAs($otherAdmin)->put(route('users.update', $this->admin), [
            'name' => $this->admin->name,
            'email' => $this->admin->email,
            'role' => 'user',
        ])->assertForbidden();

        $this->assertTrue($this->admin->fresh()->hasRole('admin'));
        $this->assertTrue($otherAdmin->fresh()->hasRole('user'));
    }

    #[DataProvider('portalRoles')]
    public function test_the_same_creation_form_creates_portal_accounts(string $role, string $model, string $notification): void
    {
        $email = "{$role}@example.test";
        $this->post(route('users.store'), [
            'name' => 'Account portale',
            'email' => $email,
            'role' => $role,
        ])->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

        $account = $model::where('email', $email)->sole();
        $this->assertSame($this->tenant->id, $account->tenant_id);
        $token = null;
        Notification::assertSentTo($account, $notification, function ($message) use (&$token): bool {
            $token = $message->token;

            return true;
        });

        Auth::guard('web')->logout();
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $email,
            'broker' => $role === 'worker' ? 'workers' : 'agents',
            'password' => 'PasswordTest!123',
            'password_confirmation' => 'PasswordTest!123',
        ])->assertRedirect(route('login'));
        $this->post(route('login'), ['email' => $email, 'password' => 'PasswordTest!123'])
            ->assertRedirect(route($role === 'worker'
                ? (config('features.agenda') ? 'wo.agenda.index' : 'wo.work-orders.index')
                : (config('features.agenda') ? 'sa.agenda.index' : 'sa.sales-cases.index')));
        $this->assertAuthenticatedAs($account, $role);
    }

    public static function portalRoles(): array
    {
        return [
            'operaio' => ['worker', Worker::class, WorkerResetPassword::class],
            'agente' => ['agent', Agent::class, AgentResetPassword::class],
        ];
    }

    public function test_a_future_web_role_cannot_be_confused_with_a_portal_role(): void
    {
        Role::findOrCreate('worker', 'web');
        $this->post(route('users.store'), [
            'name' => 'Utente gestionale',
            'email' => 'gestionale@example.test',
            'role' => 'web:worker',
        ])->assertRedirect(route('users.index'))->assertSessionHasNoErrors();

        $account = User::where('email', 'gestionale@example.test')->sole();
        $this->assertSame(['worker'], $account->getRoleNames()->all());
        $this->assertDatabaseMissing('workers', ['email' => $account->email]);
    }

    public function test_a_concurrent_email_conflict_is_reported_as_a_validation_error(): void
    {
        try {
            AccountEmailValidation::run(fn () => Worker::create([
                'name' => 'Duplicato',
                'email' => $this->admin->email,
                'password' => 'password-di-prova',
            ]), 'admin_email');
            $this->fail('La collisione deve essere segnalata.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('admin_email', $exception->errors());
        }

        $this->assertDatabaseMissing('workers', ['email' => $this->admin->email]);
    }
}
