<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Jobs\Middleware\RequireTenantContext;
use App\Jobs\RunTenantAutomation;
use App\Models\Conto;
use App\Models\FatturapaNotification;
use App\Models\PianoDeiConti;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Worker;
use App\Services\TenantContext;
use App\Services\HeldTenantJobs;
use App\Support\TenantTransitionLock;
use Database\Seeders\TenantTestSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenantContextTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('tenantMaintenanceCommands')]
    public function test_maintenance_commands_require_an_explicit_tenant(string $command): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->once();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('--tenant');
        Artisan::call($command);
    }

    public static function tenantMaintenanceCommands(): array
    {
        return [
            ['fatturapa:link-purchase-metadata'],
            ['fatturapa:test'],
            ['fatturapa:simulate'],
            ['products:check-unmatched'],
            ['products:backfill-supplier-code-aliases'],
            ['accounting:backfill-conto-deducibilita'],
        ];
    }

    public function test_accounting_backfill_only_updates_the_selected_tenant(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->once();
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $a->featureSettings()->update(['accounting' => true]);
        $accounts = [];

        foreach ([$a, $b] as $tenant) {
            $accounts[] = app(TenantContext::class)->runForJob($tenant->id, function () {
                $plan = PianoDeiConti::create(['name' => 'Piano']);
                return Conto::create([
                    'piano_dei_conti_id' => $plan->id, 'code' => '100',
                    'name' => 'Conto', 'type' => 'expense', 'deducibilita_percentuale' => 0,
                ]);
            });
        }

        $this->assertSame(0, Artisan::call('accounting:backfill-conto-deducibilita', [
            '--tenant' => (string) $a->id, 'value' => '50',
        ]));
        $this->assertDatabaseHas('conti', ['id' => $accounts[0]->id, 'deducibilita_percentuale' => 50]);
        $this->assertDatabaseHas('conti', ['id' => $accounts[1]->id, 'deducibilita_percentuale' => 0]);
        $this->assertFalse(app(TenantContext::class)->isResolved());
    }

    public function test_admin_promotion_is_restricted_to_the_selected_tenant(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->times(3);
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('user', 'web');
        $user = User::factory()->create(['tenant_id' => $b->id]);
        $user->syncRoles(['user']);

        try {
            Artisan::call('users:make-admin', ['email' => $user->email]);
            $this->fail('Il tenant deve essere obbligatorio.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('--tenant', $exception->getMessage());
        }

        $this->assertSame(1, Artisan::call('users:make-admin', [
            'email' => $user->email, '--tenant' => (string) $a->id,
        ]));
        $this->assertTrue($user->fresh()->hasRole('user'));
        $this->assertSame(0, Artisan::call('users:make-admin', [
            'email' => $user->email, '--tenant' => (string) $b->id,
        ]));
        $this->assertSame(['admin'], $user->fresh()->getRoleNames()->all());
        $this->assertFalse(app(TenantContext::class)->isResolved());
    }

    public function test_purchase_metadata_cannot_be_linked_to_another_tenant_receipt(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->twice();
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $metadata = app(TenantContext::class)->runForJob($a->id, fn () => FatturapaNotification::create([
            'notification_type' => 'Metadati', 'status' => 'pending',
            'notification_data' => ['Direzione' => 'Acquisto', 'Tipo' => 'MetaDati', 'IdentificativoSdI' => '123'],
        ]));
        $makeReceipt = fn (Tenant $tenant) => app(TenantContext::class)->runForJob($tenant->id, fn () => FatturapaNotification::create([
            'notification_type' => 'Ricezione', 'status' => 'pending',
            'notification_data' => ['Direzione' => 'Acquisto', 'Tipo' => 'Ricezione', 'IdentificativoSdI' => '123'],
        ]));
        $makeReceipt($b);

        $this->assertSame(0, Artisan::call('fatturapa:link-purchase-metadata', ['--tenant' => (string) $a->id]));
        $this->assertDatabaseHas('fatturapa_notifications', ['id' => $metadata->id, 'parent_notification_id' => null]);

        $receipt = $makeReceipt($a);
        $this->assertSame(0, Artisan::call('fatturapa:link-purchase-metadata', ['--tenant' => (string) $a->id]));
        $this->assertDatabaseHas('fatturapa_notifications', ['id' => $metadata->id, 'parent_notification_id' => $receipt->id]);
        $this->assertFalse(app(TenantContext::class)->isResolved());
    }

    #[DataProvider('guards')]
    public function test_context_is_resolved_from_each_authenticated_account(string $guard, string $model): void
    {
        $tenant = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $account = $this->account($model, $tenant);
        $this->actingAs($account, $guard);

        $context = app(TenantContext::class);
        $this->assertSame($tenant->id, $context->resolveForGuard($guard)->id);
        $context->assertTenant($tenant->id);
    }

    public static function guards(): array
    {
        return [
            'web' => ['web', User::class],
            'worker' => ['worker', Worker::class],
            'agent' => ['agent', Agent::class],
        ];
    }

    #[DataProvider('guardedBusinessRoutes')]
    public function test_business_routes_reject_missing_and_suspended_tenants_before_binding(
        string $guard,
        string $model,
        string $path,
    ): void {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $account = $this->account($model, $tenant);
        $this->actingAs($account, $guard);

        $this->get($path)->assertNotFound();
        $tenant->update(['status' => Tenant::STATUS_SUSPENDED]);
        $this->get($path)->assertForbidden();
        $tenant->update(['status' => Tenant::STATUS_ACTIVE]);
        $account->tenant()->dissociate();
        $account->save();
        $this->get($path)->assertForbidden();
    }

    public static function guardedBusinessRoutes(): array
    {
        return [
            'web' => ['web', User::class, '/products/999999999'],
            'worker' => ['worker', Worker::class, '/wo/work-orders/999999999'],
            'agent' => ['agent', Agent::class, '/sa/sales-cases/999999999'],
        ];
    }

    public function test_home_allows_guests_but_checks_the_tenant_of_authenticated_users(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $this->get('/')->assertRedirect(route('login'));

        $tenant = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $this->actingAs($this->account(User::class, $tenant));
        $this->get('/')->assertOk();
        $tenant->update(['status' => Tenant::STATUS_SUSPENDED]);
        $this->get('/')->assertForbidden();
    }

    public function test_another_tenant_is_not_authorized(): void
    {
        $a = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'Azienda B', 'status' => Tenant::STATUS_ACTIVE]);
        $this->actingAs($this->account(User::class, $a));
        $context = app(TenantContext::class);
        $context->resolveForGuard('web');

        $this->expectException(AuthorizationException::class);
        $context->assertTenant($b->id);
    }

    public function test_suspended_tenant_is_rejected_even_if_account_has_stale_data(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $this->actingAs($this->account(User::class, $tenant));
        $tenant->update(['status' => Tenant::STATUS_SUSPENDED]);

        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->resolveForGuard('web');
    }

    public function test_account_without_tenant_is_rejected(): void
    {
        $this->actingAs(User::factory()->create());

        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->resolveForGuard('web');
    }

    public function test_unauthenticated_account_is_rejected(): void
    {
        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->resolveForGuard('web');
    }

    public function test_unknown_guard_is_rejected(): void
    {
        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->resolveForGuard('platform');
    }

    public function test_current_membership_is_reloaded_from_the_database(): void
    {
        $a = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'Azienda B', 'status' => Tenant::STATUS_ACTIVE]);
        $account = $this->account(User::class, $a);
        $this->actingAs($account);
        User::query()->whereKey($account->id)->update(['tenant_id' => $b->id]);

        $this->assertSame($b->id, app(TenantContext::class)->resolveForGuard('web')->id);
    }

    public function test_inactive_portal_account_is_rejected(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $account = $this->account(Worker::class, $tenant);
        $this->actingAs($account, 'worker');
        $account->update(['is_active' => false]);

        $this->expectException(AuthorizationException::class);
        app(TenantContext::class)->resolveForGuard('worker');
    }

    public function test_context_must_be_cleared_before_switching_accounts(): void
    {
        $a = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'Azienda B', 'status' => Tenant::STATUS_ACTIVE]);
        $context = app(TenantContext::class);
        $this->actingAs($this->account(User::class, $a));
        $context->resolveForGuard('web');
        $this->actingAs($this->account(User::class, $b));

        try {
            $context->resolveForGuard('web');
            $this->fail('Il cambio di account deve richiedere la pulizia del contesto.');
        } catch (LogicException) {
            $this->assertSame($b->id, $context->resolveForGuard('web')->id);
        }

        $context->clear();
        $this->expectException(LogicException::class);
        $context->current();
    }

    public function test_middleware_resolves_before_binding_and_clears_between_requests(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $a = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'Azienda B', 'status' => Tenant::STATUS_ACTIVE]);
        $userA = $this->account(User::class, $a);
        $userB = $this->account(User::class, $b);

        Route::bind('tenant_probe', fn () => app(TenantContext::class)->current()->id);
        Route::middleware(['web', 'tenant:web'])->get(
            '/tenant-context-test/{tenant_probe}',
            fn (int $tenant_probe) => response()->json(['tenant' => $tenant_probe]),
        );

        $this->actingAs($userA)->get('/tenant-context-test/example')
            ->assertOk()->assertJson(['tenant' => $a->id]);
        $this->actingAs($userB)->get('/tenant-context-test/example')
            ->assertOk()->assertJson(['tenant' => $b->id]);
    }

    public function test_middleware_clears_context_when_downstream_fails(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $this->actingAs($this->account(User::class, $tenant));
        Route::middleware(['web', 'tenant:web'])->get('/tenant-context-failure', function () {
            abort(403);
        });

        $this->get('/tenant-context-failure')->assertForbidden();
        $this->expectException(LogicException::class);
        app(TenantContext::class)->current();
    }

    public function test_test_seeder_creates_two_tenants_without_touching_existing_records(): void
    {
        $existing = Tenant::create(['name' => 'Esistente', 'status' => Tenant::STATUS_SUSPENDED]);
        $existingFixture = Tenant::create(['name' => 'Azienda prova A', 'status' => Tenant::STATUS_SUSPENDED]);
        $companyACountBeforeSeeding = Tenant::query()->where('name', 'Azienda prova A')->count();
        $companyBCountBeforeSeeding = Tenant::query()->where('name', 'Azienda prova B')->count();
        $this->seed(TenantTestSeeder::class);
        $this->seed(TenantTestSeeder::class);

        $this->assertSame($companyACountBeforeSeeding, Tenant::query()->where('name', 'Azienda prova A')->count());
        $this->assertSame(
            max(1, $companyBCountBeforeSeeding),
            Tenant::query()->where('name', 'Azienda prova B')->count(),
        );
        $this->assertSame(Tenant::STATUS_SUSPENDED, $existing->fresh()->status);
        $this->assertSame(Tenant::STATUS_SUSPENDED, $existingFixture->fresh()->status);
    }

    public function test_job_context_is_isolated_and_cleared_between_jobs(): void
    {
        $a = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'Azienda B', 'status' => Tenant::STATUS_ACTIVE]);
        $context = app(TenantContext::class);
        $job = new \stdClass();

        $first = (new RequireTenantContext($a->id))->handle($job, fn () => $context->current()->id);
        $second = (new RequireTenantContext($b->id))->handle($job, fn () => $context->current()->id);

        $this->assertSame($a->id, $first);
        $this->assertSame($b->id, $second);
        $this->expectException(LogicException::class);
        $context->current();
    }

    public function test_job_context_is_cleared_after_exception(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $context = app(TenantContext::class);

        try {
            (new RequireTenantContext($tenant->id))->handle(new \stdClass(), function () {
                throw new \RuntimeException('Errore di prova');
            });
            $this->fail('Il job deve propagare l’errore.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Errore di prova', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $context->current();
    }

    public function test_job_for_suspended_tenant_does_not_run(): void
    {
        $tenant = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_SUSPENDED]);
        $executed = false;
        try {
            (new RequireTenantContext($tenant->id))->handle(new \stdClass(), function () use (&$executed) {
                $executed = true;
            });
            $this->fail('Un job di un’azienda sospesa non deve partire.');
        } catch (AuthorizationException) {
            $this->assertFalse($executed);
        }
    }

    public function test_job_for_missing_tenant_does_not_run(): void
    {
        $executed = false;
        try {
            (new RequireTenantContext(999999999))->handle(new \stdClass(), function () use (&$executed) {
                $executed = true;
            });
            $this->fail('Un job senza azienda valida non deve partire.');
        } catch (AuthorizationException) {
            $this->assertFalse($executed);
        }
    }

    public function test_database_job_waits_without_consuming_attempts_until_tenant_and_feature_are_active(): void
    {
        $tenant = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_SUSPENDED]);
        $tenant->featureSettings()->update(['assistance' => false]);
        $queueName = 'tenant-test-'.Str::uuid();
        $queue = Queue::connection('database');
        $queue->pushRaw('{"job":"test"}', $queueName);
        $reserved = $queue->pop($queueName);
        $job = new class($reserved) {
            public function __construct(public $job) {}
        };
        $executed = false;
        (new RequireTenantContext($tenant->id, 'assistance'))->handle($job, function () use (&$executed): void {
            $executed = true;
        });
        $this->assertFalse($executed);
        $this->assertDatabaseHas('tenant_held_jobs', ['tenant_id' => $tenant->id, 'attempts' => 0]);
        $this->assertDatabaseMissing('jobs', ['queue' => $queueName]);
        $this->assertSame(0, app(HeldTenantJobs::class)->releaseReady());

        $tenant->update(['status' => Tenant::STATUS_ACTIVE]);
        $this->assertSame(0, app(HeldTenantJobs::class)->releaseReady());
        $tenant->featureSettings()->update(['assistance' => true]);
        $this->assertSame(1, app(HeldTenantJobs::class)->releaseReady());
        $this->assertDatabaseMissing('tenant_held_jobs', ['tenant_id' => $tenant->id]);
        $restored = $queue->pop($queueName);
        $this->assertSame(1, $restored->attempts());
        $job->job = $restored;
        $this->assertSame($tenant->id, (new RequireTenantContext($tenant->id, 'assistance'))
            ->handle($job, fn () => app(TenantContext::class)->current()->id));
        $restored->delete();
    }

    public function test_real_queued_automation_resumes_after_reactivation(): void
    {
        $tenant = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_SUSPENDED]);
        $tenant->featureSettings()->update(['assistance' => true]);
        $queueName = 'tenant-test-'.Str::uuid();
        $queue = Queue::connection('database');
        $queue->push(new RunTenantAutomation($tenant->id, 'assistance-expire'), '', $queueName);
        $queue->pop($queueName)->fire();
        $this->assertDatabaseHas('tenant_held_jobs', ['tenant_id' => $tenant->id, 'attempts' => 0]);

        $tenant->update(['status' => Tenant::STATUS_ACTIVE]);
        $this->assertSame(1, app(HeldTenantJobs::class)->releaseReady());
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->twice();
        $queue->pop($queueName)->fire();
        $this->assertDatabaseMissing('tenant_held_jobs', ['tenant_id' => $tenant->id]);
        $this->assertDatabaseMissing('jobs', ['queue' => $queueName]);
    }

    public function test_stale_reservation_cannot_park_a_job_reserved_by_another_worker(): void
    {
        $queueName = 'tenant-test-'.Str::uuid();
        $queue = Queue::connection('database');
        $queue->pushRaw('{"job":"test"}', $queueName);
        $reserved = $queue->pop($queueName);
        DB::table('jobs')->where('id', $reserved->getJobId())->increment('attempts');

        try {
            app(HeldTenantJobs::class)->park($reserved, 1, 'assistance');
            $this->fail('Una prenotazione scaduta non deve spostare il lavoro.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('non è più riservato', $exception->getMessage());
            $this->assertDatabaseHas('jobs', ['id' => $reserved->getJobId(), 'queue' => $queueName]);
        } finally {
            $reserved->delete();
        }
    }

    public function test_held_job_for_deleted_tenant_is_requeued_to_fail_explicitly(): void
    {
        $queueName = 'tenant-test-'.Str::uuid();
        $queue = Queue::connection('database');
        $queue->pushRaw('{"job":"test"}', $queueName);
        $reserved = $queue->pop($queueName);
        $missingId = (int) DB::table('tenants')->max('id') + 100000;
        app(HeldTenantJobs::class)->park($reserved, $missingId, 'assistance');
        $this->assertSame(1, app(HeldTenantJobs::class)->releaseReady());
        $restored = $queue->pop($queueName);
        try {
            (new RequireTenantContext($missingId, 'assistance'))->handle(
                new class($restored) {
                    public function __construct(public $job) {}
                },
                fn () => $this->fail('Azienda inesistente.'),
            );
            $this->fail('Il job deve fallire.');
        } catch (AuthorizationException $exception) {
            $this->assertStringContainsString('inesistente', $exception->getMessage());
        } finally {
            $restored->delete();
        }
    }

    private function account(string $model, Tenant $tenant): User|Worker|Agent
    {
        if ($model === User::class) {
            $account = User::factory()->create();
            $account->assignRole(Role::findOrCreate('user', 'web'));
        } else {
            $account = $model::create([
                'name' => 'Account di prova',
                'email' => 'account-' . $tenant->id . '@example.test',
                'password' => 'password-di-prova',
                'is_active' => true,
            ]);
        }

        $account->tenant()->associate($tenant);
        $account->save();

        return $account;
    }
}
