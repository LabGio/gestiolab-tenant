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
            'features_present' => '1',
            'features' => ['workorder', 'agenda'],
            'numbering' => ['invoice_start' => 42, 'ddt_start' => 8],
        ])->assertRedirect(route('platform.index'))->assertSessionHas('success');

        $admin = User::where('email', 'admin@example.test')->sole();
        $this->assertSame('Nuova azienda', $admin->tenant->name);
        $this->assertSame(['admin'], $admin->getRoleNames()->all());
        $this->assertTrue($admin->tenant->featureSettings->workorder);
        $this->assertTrue($admin->tenant->featureSettings->agenda);
        $this->assertFalse($admin->tenant->featureSettings->accounting);
        $this->assertDatabaseHas('tenant_document_numbering', [
            'tenant_id' => $admin->tenant_id,
            'start_year' => now()->year,
            'invoice_start' => 42,
            'credit_note_start' => 1,
            'ddt_start' => 8,
            'quote_start' => 1,
            'order_start' => 1,
        ]);
        $this->put(route('platform.tenants.features.update', $admin->tenant), [
            'features_present' => '1',
            'features' => ['accounting'],
        ])->assertRedirect(route('platform.index'))->assertSessionHas('success');
        $admin->tenant->featureSettings->refresh();
        $this->assertTrue($admin->tenant->featureSettings->accounting);
        $this->assertFalse($admin->tenant->featureSettings->workorder);
        $this->assertDatabaseHas('audit_logs', [
            'actor_type' => 'platform',
            'actor_id' => $account->id,
            'model_type' => \App\Models\TenantFeature::class,
            'model_id' => $admin->tenant_id,
            'message' => 'db.model.updated',
        ]);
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

    public function test_only_platform_can_update_valid_tenant_features(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = \App\Models\Tenant::create(['name' => 'Azienda', 'status' => 'active']);
        $tenant->featureSettings()->delete();
        $account = PlatformAccount::create([
            'name' => 'Piattaforma',
            'email' => 'platform@example.test',
            'password' => 'PasswordTest!123',
            'is_active' => true,
        ]);
        $account->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));
        $this->actingAs($account, 'platform')
            ->put(route('platform.tenants.features.update', $tenant), [
                'features_present' => '1', 'features' => ['unknown'],
            ])->assertSessionHasErrors('features.0');
        $this->assertDatabaseMissing('tenant_features', ['tenant_id' => $tenant->id]);
        $this->put(route('platform.tenants.features.update', $tenant), [
            'features_present' => '1',
        ])->assertRedirect(route('platform.index'))->assertSessionHasNoErrors();
        $this->assertFalse($tenant->featureSettings->accounting);
        Auth::guard('platform')->logout();
        $this->put(route('platform.tenants.features.update', $tenant), [
            'features_present' => '1', 'features' => ['accounting'],
        ])->assertRedirect(route('login'));
        $this->assertFalse($tenant->featureSettings->fresh()->accounting);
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

    public function test_invalid_initial_document_numbers_are_rejected(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $account = PlatformAccount::create([
            'name' => 'Piattaforma',
            'email' => 'platform@example.test',
            'password' => 'PasswordTest!123',
            'is_active' => true,
        ]);
        $account->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));
        $this->actingAs($account, 'platform')->post(route('platform.tenants.store'), [
            'tenant_name' => 'Azienda',
            'admin_name' => 'Amministratore',
            'admin_email' => 'admin@example.test',
            'features_present' => '1',
            'numbering' => ['invoice_start' => 0],
        ])->assertSessionHasErrors('numbering.invoice_start');
        $this->assertDatabaseMissing('tenants', ['name' => 'Azienda']);
    }
}
