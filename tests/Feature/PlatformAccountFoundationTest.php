<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Models\PlatformAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use Database\Seeders\PlatformRolesSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Exceptions\GuardDoesNotMatch;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlatformAccountFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_account_can_have_both_separate_platform_roles(): void
    {
        $this->seed(PlatformRolesSeeder::class);
        $this->seed(PlatformRolesSeeder::class);
        $account = PlatformAccount::create([
            'name' => 'Piattaforma test',
            'email' => 'platform@example.test',
            'password' => 'password-di-prova',
            'is_active' => true,
        ]);
        $account->assignRole(PlatformAccount::ROLE_ADMIN, PlatformAccount::ROLE_SUPPORT_SUPER);

        $this->assertTrue($account->hasRole(PlatformAccount::ROLE_ADMIN));
        $this->assertTrue($account->hasRole(PlatformAccount::ROLE_SUPPORT_SUPER));
        $this->assertSame(2, Role::where('guard_name', 'platform')->count());
        $this->actingAs($account, 'platform');
        $this->assertSame($account->id, Auth::guard('platform')->id());
        $this->assertNull(Auth::guard('web')->user());

        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->resolveForGuard('platform');
    }

    public function test_platform_role_cannot_be_assigned_to_a_business_user(): void
    {
        $this->seed(PlatformRolesSeeder::class);
        $role = Role::findByName(PlatformAccount::ROLE_SUPPORT_SUPER, 'platform');

        $this->expectException(GuardDoesNotMatch::class);
        User::factory()->create()->assignRole($role);
    }

    public function test_platform_admin_does_not_inherit_the_support_role(): void
    {
        $this->seed(PlatformRolesSeeder::class);
        $account = PlatformAccount::create([
            'name' => 'Amministratore test',
            'email' => 'platform-admin@example.test',
            'password' => 'password-di-prova',
            'is_active' => true,
        ]);
        $account->assignRole(PlatformAccount::ROLE_ADMIN);

        $this->assertTrue($account->hasRole(PlatformAccount::ROLE_ADMIN));
        $this->assertFalse($account->hasRole(PlatformAccount::ROLE_SUPPORT_SUPER));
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
            ->assertDontSee(PlatformAccount::ROLE_ADMIN)
            ->assertDontSee(PlatformAccount::ROLE_SUPPORT_SUPER);
        $this->get(route('users.edit', $target))
            ->assertOk()
            ->assertDontSee(PlatformAccount::ROLE_ADMIN)
            ->assertDontSee(PlatformAccount::ROLE_SUPPORT_SUPER);

        $this->post(route('users.store'), [
            'name' => 'Nuovo utente test',
            'email' => 'new-user@example.test',
            'role' => PlatformAccount::ROLE_ADMIN,
        ])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'new-user@example.test']);

        $this->put(route('users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'role' => PlatformAccount::ROLE_SUPPORT_SUPER,
        ])->assertSessionHasErrors('role');
    }
}
