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

    public function test_audit_database_failure_is_reported_to_platform_without_blocking_business(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $path = tempnam(sys_get_temp_dir(), 'audit-alert-');
        $this->assertNotFalse($path);
        $connection = config('audit.db_connection');
        config()->set('audit.failure_file', $path);

        try {
            $account = PlatformAccount::create([
                'name' => 'Piattaforma', 'email' => 'platform@example.test',
                'password' => 'PasswordTest!123', 'is_active' => true,
            ]);
            $account->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));
            config()->set('audit.db_connection', 'nonexistent_audit_connection');
            $tenant = \App\Models\Tenant::create(['name' => 'Azienda', 'status' => 'active']);
            $this->assertDatabaseHas('tenants', ['id' => $tenant->id]);
            $alert = app(\App\Services\AuditDatabaseFailure::class);
            $firstToken = $alert->current();
            $this->assertMatchesRegularExpression('/\A[a-f0-9]{32}\z/', $firstToken);
            $this->assertStringNotContainsString('Azienda', file_get_contents($path));
            \Illuminate\Support\Facades\Log::channel('audit_db')->info('token riservato da non copiare');
            $latestToken = $alert->current();
            $this->assertNotSame($firstToken, $latestToken);
            config()->set('audit.db_connection', $connection);

            $this->post(route('platform.audit.failure.acknowledge'), ['token' => $latestToken])
                ->assertRedirect(route('login'));
            $this->actingAs($account, 'platform');
            $page = view('platform.index', [
                'auditFailureToken' => $alert->current(),
                'tenants' => collect(), 'features' => [], 'numberingStarts' => [],
                'missedReminders' => collect(), 'orphanedAutomations' => collect(), 'uncertainMail' => collect(),
                'errors' => new \Illuminate\Support\ViewErrorBag(),
            ])->render();
            $this->assertStringContainsString("La scrittura dell'audit nel database", $page);
            $this->post(route('platform.audit.failure.acknowledge'), ['token' => $firstToken])
                ->assertSessionHasErrors('audit');
            $this->assertSame($latestToken, $alert->current());
            $this->post(route('platform.audit.failure.acknowledge'), ['token' => $latestToken])
                ->assertSessionHas('success');
            $this->assertNull($alert->current());
        } finally {
            config()->set('audit.db_connection', $connection);
            unlink($path);
        }
    }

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
        ])->assertRedirect(route('platform.tenants.show', $admin->tenant))->assertSessionHas('success');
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
        ])->assertRedirect(route('platform.tenants.show', $tenant))->assertSessionHasNoErrors();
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

    public function test_platform_company_page_is_separate_and_restricted(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = \App\Models\Tenant::create(['name' => 'Azienda Alfa', 'status' => 'active']);
        $other = \App\Models\Tenant::create(['name' => 'Azienda Beta', 'status' => 'suspended']);
        $settings = $tenant->fatturapaSettings;
        $settings->api_key = 'synthetic-private-key';
        $settings->save();
        $account = PlatformAccount::create([
            'name' => 'Piattaforma', 'email' => 'platform@example.test',
            'password' => 'PasswordTest!123', 'is_active' => true,
        ]);
        $account->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));

        $this->get(route('platform.tenants.show', $tenant))->assertRedirect(route('login'));
        $this->actingAs($account, 'platform')->get(route('platform.index'))
            ->assertOk()->assertSee(route('platform.tenants.show', $tenant))
            ->assertSee(route('platform.tenants.show', $other));
        $this->get(route('platform.tenants.show', $tenant))->assertOk()
            ->assertSee('Azienda Alfa')->assertDontSee('Azienda Beta')
            ->assertSee('Impostazioni assistenza')->assertSee('Impostazioni FatturaPA')
            ->assertSee('Chiave API: configurata')->assertDontSee('synthetic-private-key');
        $this->get(route('platform.tenants.show', $other))->assertOk()
            ->assertSee('Azienda Beta')->assertSee('Sospesa')->assertDontSee('Azienda Alfa');

        Auth::guard('platform')->logout();
        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin, 'web')->get(route('platform.tenants.show', $tenant))
            ->assertRedirect(route('login'));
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
