<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Models\PlatformAccount;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlatformTenantManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_admin_creates_a_tenant_and_its_first_admin(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        Notification::fake();
        Role::findOrCreate('admin', 'web');
        $account = PlatformAccount::create([
            'name' => 'Piattaforma',
            'email' => 'platform@example.test',
            'password' => 'PasswordTest!123',
            'is_active' => true,
        ]);
        $account->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));

        $this->actingAs($account, 'platform')->post(route('platform.tenants.store'), [
            'tenant_name' => 'Nuova azienda',
            'admin_name' => 'Primo amministratore',
            'admin_email' => 'admin@example.test',
        ])->assertRedirect(route('platform.index'))->assertSessionHas('success');

        $admin = User::where('email', 'admin@example.test')->sole();
        $this->assertSame('Nuova azienda', $admin->tenant->name);
        $this->assertSame(['admin'], $admin->getRoleNames()->all());
        $token = null;
        Notification::assertSentTo($admin, ResetPassword::class, function ($notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });
        $this->assertDatabaseHas('audit_logs', [
            'actor_type' => 'platform',
            'actor_id' => $account->id,
            'model_type' => User::class,
            'model_id' => $admin->id,
        ]);
        DB::table('audit_logs')->insert([
            ['tenant_id' => $admin->tenant_id, 'level' => 'INFO', 'message' => 'evento aziendale'],
            ['tenant_id' => null, 'level' => 'INFO', 'message' => 'evento piattaforma'],
        ]);
        $this->get(route('platform.audit'))->assertOk()
            ->assertSee('evento aziendale')->assertSee('evento piattaforma');

        Auth::guard('platform')->logout();
        Auth::shouldUse('web');
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => $admin->email,
            'password' => 'PasswordTest!123',
            'password_confirmation' => 'PasswordTest!123',
        ])->assertRedirect(route('login'));
        $this->post(route('login'), [
            'email' => $admin->email,
            'password' => 'PasswordTest!123',
        ])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_an_inactive_platform_account_cannot_manage_tenants(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $account = PlatformAccount::create([
            'name' => 'Piattaforma',
            'email' => 'platform@example.test',
            'password' => 'PasswordTest!123',
            'is_active' => true,
        ]);
        $account->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));
        $this->actingAs($account, 'platform');
        $account->update(['is_active' => false]);

        $this->get(route('platform.index'))->assertForbidden();
    }
}
