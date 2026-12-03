<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Models\PlatformAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Database\Seeders\PlatformRolesSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Exceptions\GuardDoesNotMatch;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlatformAccountFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_account_has_one_platform_role_and_a_separate_guard(): void
    {
        $this->seed(PlatformRolesSeeder::class);
        $this->seed(PlatformRolesSeeder::class);
        $account = PlatformAccount::create([
            'name' => 'Piattaforma test',
            'email' => 'platform@example.test',
            'password' => 'password-di-prova',
            'is_active' => true,
        ]);
        $account->assignRole(PlatformAccount::ROLE_ADMIN);

        $this->assertTrue($account->hasRole(PlatformAccount::ROLE_ADMIN));
        $this->assertSame(1, Role::where('guard_name', 'platform')->count());
        $this->actingAs($account, 'platform');
        $this->assertSame($account->id, Auth::guard('platform')->id());
        $this->assertNull(Auth::guard('web')->user());

        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->resolveForGuard('platform');
    }

    public function test_platform_role_cannot_be_assigned_to_a_business_user(): void
    {
        $this->seed(PlatformRolesSeeder::class);
        $role = Role::findByName(PlatformAccount::ROLE_ADMIN, 'platform');

        $this->expectException(GuardDoesNotMatch::class);
        User::factory()->create()->assignRole($role);
    }

    public function test_database_rejects_a_second_role_on_the_same_platform_account(): void
    {
        $this->seed(PlatformRolesSeeder::class);
        $account = PlatformAccount::create([
            'name' => 'Amministratore test',
            'email' => 'platform-admin@example.test',
            'password' => 'password-di-prova',
            'is_active' => true,
        ]);
        $account->assignRole(PlatformAccount::ROLE_ADMIN);
        $other = Role::findOrCreate('another_platform_role', 'platform');

        $this->expectException(QueryException::class);
        $account->assignRole($other);
    }

    public function test_database_rejects_a_second_platform_account(): void
    {
        PlatformAccount::create([
            'name' => 'Primo',
            'email' => 'platform-one@example.test',
            'password' => 'password-di-prova',
        ]);

        $this->expectException(QueryException::class);
        PlatformAccount::create([
            'name' => 'Secondo',
            'email' => 'platform-two@example.test',
            'password' => 'password-di-prova',
        ]);
    }

    public function test_business_user_management_does_not_list_or_accept_platform_roles(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $this->seed(PlatformRolesSeeder::class);
        $adminRole = Role::findOrCreate('admin', 'web');
        $admin = User::factory()->create();
        $admin->tenant()->associate(Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]));
        $admin->save();
        $admin->assignRole($adminRole);
        $target = User::factory()->create(['tenant_id' => $admin->tenant_id]);

        $this->actingAs($admin)->get(route('users.create'))
            ->assertOk()
            ->assertDontSee(PlatformAccount::ROLE_ADMIN);
        $this->get(route('users.edit', $target))
            ->assertOk()
            ->assertDontSee(PlatformAccount::ROLE_ADMIN);

        $this->post(route('users.store'), [
            'name' => 'Nuovo utente test',
            'email' => 'new-user@example.test',
            'role' => PlatformAccount::ROLE_ADMIN,
        ])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'new-user@example.test']);

        $this->put(route('users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'role' => PlatformAccount::ROLE_ADMIN,
        ])->assertSessionHasErrors('role');
    }
}
