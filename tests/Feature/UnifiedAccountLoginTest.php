<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Models\Agent;
use App\Models\PlatformAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UnifiedAccountLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
    }

    #[DataProvider('accountTypes')]
    public function test_one_login_routes_each_account_to_its_portal(string $type, string $guard): void
    {
        $account = $this->makeAccount($type);

        $response = $this->post(route('login'), [
            'email' => strtoupper($account->email),
            'password' => 'PasswordTest!123',
        ]);

        $route = match ($guard) {
            'web' => 'dashboard',
            'worker' => config('features.agenda') ? 'wo.agenda.index' : 'wo.work-orders.index',
            'agent' => config('features.agenda') ? 'sa.agenda.index' : 'sa.sales-cases.index',
            'platform' => 'platform.index',
        };
        $response->assertRedirect(route($route));
        $this->assertAuthenticatedAs($account, $guard);
    }

    public static function accountTypes(): array
    {
        return [
            'gestionale' => ['user', 'web'],
            'operaio' => ['worker', 'worker'],
            'agente' => ['agent', 'agent'],
            'piattaforma' => ['platform', 'platform'],
        ];
    }

    public function test_inactive_accounts_and_suspended_tenants_cannot_log_in(): void
    {
        $worker = $this->makeAccount('worker');
        $worker->update(['is_active' => false]);
        $this->post(route('login'), ['email' => $worker->email, 'password' => 'PasswordTest!123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('worker');

        $user = $this->makeAccount('user');
        $user->tenant->update(['status' => Tenant::STATUS_SUSPENDED]);
        $this->post(route('login'), ['email' => $user->email, 'password' => 'PasswordTest!123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_a_business_account_without_a_role_cannot_log_in(): void
    {
        $account = $this->makeAccount('user');
        $account->syncRoles([]);

        $this->post(route('login'), ['email' => $account->email, 'password' => 'PasswordTest!123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }

    public function test_a_session_loses_access_if_its_business_role_is_removed(): void
    {
        $account = $this->makeAccount('user');
        $this->actingAs($account, 'web');
        $account->syncRoles([]);

        $this->get(route('dashboard'))->assertForbidden();
    }

    public function test_a_suspended_business_account_loses_access_to_an_existing_session(): void
    {
        $account = $this->makeAccount('user');
        $this->actingAs($account, 'web');
        $account->update(['is_active' => false]);

        $this->get(route('dashboard'))->assertForbidden();
    }

    public function test_logging_in_with_another_account_clears_the_previous_guard(): void
    {
        $worker = $this->makeAccount('worker');
        $agent = $this->makeAccount('agent');
        $this->actingAs($worker, 'worker');

        $this->post(route('login'), ['email' => $agent->email, 'password' => 'PasswordTest!123']);

        $this->assertGuest('worker');
        $this->assertAuthenticatedAs($agent, 'agent');
    }

    private function makeAccount(string $type): User|Worker|Agent|PlatformAccount
    {
        $data = ['name' => 'Account test', 'email' => "{$type}@example.test", 'password' => 'PasswordTest!123', 'is_active' => true];

        if ($type === 'platform') {
            $account = PlatformAccount::create($data);
            $account->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));

            return $account;
        }

        $tenant = Tenant::create(['name' => "Azienda {$type}", 'status' => Tenant::STATUS_ACTIVE]);
        $model = match ($type) {
            'user' => User::class,
            'worker' => Worker::class,
            'agent' => Agent::class,
        };
        $account = new $model($data);
        $account->tenant()->associate($tenant);
        $account->save();
        if ($account instanceof User) {
            $account->assignRole(Role::findOrCreate('user', 'web'));
        }

        return $account;
    }
}
