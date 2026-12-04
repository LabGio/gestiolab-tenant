<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockBusinessDuringTransition;
use App\Jobs\PollFatturapaNotifications;
use App\Jobs\ArchiveOldReceivedInvoices;
use App\Jobs\DownloadPoolNotificationFiles;
use App\Jobs\DownloadReceivedInvoices;
use App\Jobs\ProcessReceivedInvoices;
use App\Mail\PassiveInvoicesDownloadAllReportMail;
use App\Models\CompanyAddress;
use App\Models\CompanySetting;
use App\Models\Customer;
use App\Models\FatturapaNotification;
use App\Models\Invoice;
use App\Models\PlatformAccount;
use App\Models\Tenant;
use App\Models\TenantFatturapaSettings;
use App\Models\User;
use App\Services\FatturapaService;
use App\Services\FatturaXmlPreflightService;
use App\Services\PassiveInvoiceService;
use App\Services\TenantContext;
use App\Services\TenantFatturapaStorage;
use App\Services\TenantAutomationDispatcher;
use App\Support\TenantTransitionLock;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenantFatturapaSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_cli_simulation_never_sends_and_requires_a_confirmed_invoice_in_the_selected_tenant(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->times(5);
        $this->mock(FatturaXmlPreflightService::class)->shouldReceive('validateInvoice')->twice()->andReturn([]);
        Http::fake();
        $disk = \Mockery::mock();
        $disk->shouldReceive('put')->twice()->andReturn(true);
        Storage::shouldReceive('disk')->twice()->with('local')->andReturn($disk);

        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        foreach ([$a, $b] as $tenant) {
            $tenant->featureSettings()->update(['fatturapa_send' => true]);
        }
        [$issued, $draft] = app(TenantContext::class)->runForJob($a->id, function () {
            $company = CompanySetting::factory()->create(['vat_number' => 'IT12345678901']);
            CompanyAddress::factory()->for($company)->legal()->default()->create();
            $customer = Customer::factory()->create();

            return [
                Invoice::create(['customer_id' => $customer->id, 'invoice_date' => now(), 'status' => 'issued', 'total' => 0]),
                Invoice::create(['customer_id' => $customer->id, 'invoice_date' => now(), 'status' => 'draft', 'total' => 0]),
            ];
        });

        $this->assertSame(1, Artisan::call('fatturapa:simulate', [
            'invoice_id' => (string) $issued->id, '--tenant' => (string) $b->id,
        ]));
        try {
            Artisan::call('fatturapa:simulate', ['invoice_id' => (string) $draft->id, '--tenant' => (string) $a->id]);
            $this->fail('Una bozza non deve generare XML.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
        $this->assertSame(0, Artisan::call('fatturapa:simulate', [
            'invoice_id' => (string) $issued->id, '--tenant' => (string) $a->id,
        ]));
        $this->assertSame(0, Artisan::call('fatturapa:simulate', [
            'invoice_id' => (string) $issued->id, '--tenant' => (string) $a->id, '--dry-run' => true,
        ]));
        $this->assertSame(0, Artisan::call('fatturapa:simulate', [
            '--list' => true, '--tenant' => (string) $a->id,
        ]));
        Http::assertNothingSent();
        $this->assertDatabaseHas('invoices', ['id' => $issued->id, 'fatturapa_key' => null]);
        $this->assertFalse(app(TenantContext::class)->isResolved());
    }

    public function test_connection_command_uses_the_selected_tenant_and_reports_provider_failure(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->times(3);
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        $this->setKey($a, 'synthetic-key-one');
        $this->setKey($b, 'synthetic-key-two');
        app(TenantContext::class)->runForJob($a->id, function () {
            $company = CompanySetting::factory()->create(['is_active' => true]);
            CompanyAddress::factory()->for($company)->legal()->create([
                'address' => 'Via di prova', 'postal_code' => '00001',
                'city' => 'Roma', 'province' => 'RM', 'country' => 'IT',
            ]);
        });

        $verified = false;
        Http::fake(function () use (&$verified) {
            return Http::response($verified ? 'true' : 'false', 200, ['Content-Type' => 'application/json']);
        });
        $this->assertSame(1, Artisan::call('fatturapa:test', ['--tenant' => (string) $b->id]));
        Http::assertNothingSent();
        $this->assertSame(1, Artisan::call('fatturapa:test', ['--tenant' => (string) $a->id]));
        $this->assertFalse(app(TenantContext::class)->isResolved());

        $verified = true;
        $result = Artisan::call('fatturapa:test', ['--tenant' => (string) $a->id]);
        $this->assertSame(0, $result, Artisan::output());
        $this->assertFalse(app(TenantContext::class)->isResolved());
    }

    #[DataProvider('tenantBoundJobs')]
    public function test_fatturapa_job_rejects_another_tenant_before_doing_work(string $job): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->once();
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);

        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(TenantContext::class)->runForJob($b->id, fn () => (new $job($a->id))->handle());
    }

    #[DataProvider('tenantBoundJobs')]
    public function test_fatturapa_job_middleware_clears_context_after_failure(string $job): void
    {
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $tenant->featureSettings()->update(['fatturapa_send' => false]);
        $work = new $job($tenant->id);

        try {
            $work->middleware()[0]->handle($work, function () use ($tenant): void {
                $this->assertSame($tenant->id, app(TenantContext::class)->current()->id);
                throw new \RuntimeException('Errore di prova.');
            });
            $this->fail('Il job deve propagare il fallimento.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Errore di prova.', $exception->getMessage());
        }

        $this->assertFalse(app(TenantContext::class)->isResolved());
    }

    public static function tenantBoundJobs(): array
    {
        return [
            'polling' => [PollFatturapaNotifications::class],
            'download passive' => [DownloadReceivedInvoices::class],
            'elaborazione passive' => [ProcessReceivedInvoices::class],
            'archiviazione passive' => [ArchiveOldReceivedInvoices::class],
            'file pool' => [DownloadPoolNotificationFiles::class],
        ];
    }

    public function test_polling_dispatch_uses_each_company_interval_without_the_send_module(): void
    {
        $queueName = 'fatturapa-dispatch-'.Str::uuid();
        config([
            'queue.default' => 'database',
            'queue.connections.database.queue' => $queueName,
            'queue.connections.database.retry_after' => 360,
        ]);
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        foreach ([$a, $b] as $tenant) {
            $tenant->featureSettings()->update(['fatturapa_send' => false, 'agenda' => false, 'assistance' => false]);
        }
        $this->setKey($a, 'synthetic-key-one');
        $this->setKey($b, 'synthetic-key-two');
        $a->fatturapaSettings()->update(['polling_interval' => 60]);
        $b->fatturapaSettings()->update(['polling_interval' => 300]);
        $dispatcher = app(TenantAutomationDispatcher::class);
        $first = Carbon::parse('2026-12-03 08:00:00', 'UTC');

        $this->assertSame(1, $dispatcher->dispatchForTenant($a, $first));
        $this->assertSame(1, $dispatcher->dispatchForTenant($b, $first));
        $this->assertSame(0, $dispatcher->dispatchForTenant($a, $first->copy()->addMinute()));
        DB::table('tenant_automation_schedules')->whereIn('tenant_id', [$a->id, $b->id])->update(['pending_token' => null]);
        $this->assertSame(1, $dispatcher->dispatchForTenant($a, $first->copy()->addMinute()));
        $this->assertSame(0, $dispatcher->dispatchForTenant($b, $first->copy()->addMinute()));
        $b->fatturapaSettings()->update(['polling_enabled' => false]);
        $this->assertSame(0, $dispatcher->dispatchForTenant($b, $first->copy()->addMinutes(5)));
        $this->assertSame(3, DB::table('jobs')->where('queue', $queueName)->count());
    }

    public function test_platform_provisions_defaults_without_fixture(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        Notification::fake();
        Role::findOrCreate('admin', 'web');
        $this->actingAs($this->platform(), 'platform');

        Tenant::withoutEvents(fn () => $this->post(route('platform.tenants.store'), [
            'tenant_name' => 'A', 'admin_name' => 'Admin', 'admin_email' => 'admin@example.test',
            'features_present' => '1',
        ])->assertRedirect(route('platform.index'))->assertSessionHas('success'));
        $tenant = Tenant::where('name', 'A')->sole();
        $this->assertDatabaseHas('tenant_fatturapa_settings', [
            'tenant_id' => $tenant->id, ...TenantFatturapaSettings::DEFAULTS,
        ]);
    }

    public function test_only_platform_manages_encrypted_unique_keys_and_settings(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        $this->actingAs($this->platform(), 'platform');
        $values = array_replace(TenantFatturapaSettings::DEFAULTS, [
            'xml_progressivo_invio' => 'XYZ01', 'notifications_enabled' => true,
            'notification_email' => 'notifiche@example.test',
        ]);
        $this->put(route('platform.tenants.fatturapa.update', $a), $values)
            ->assertRedirect(route('platform.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tenant_fatturapa_settings', ['tenant_id' => $a->id, 'xml_progressivo_invio' => 'XYZ01']);
        $this->assertDatabaseHas('tenant_fatturapa_settings', ['tenant_id' => $b->id, 'xml_progressivo_invio' => '00001']);
        $this->put(route('platform.tenants.fatturapa.update', $a), array_replace($values, ['notification_email' => null]))
            ->assertSessionHasErrors('notification_email');
        $this->put(route('platform.tenants.fatturapa.update', $a), array_replace($values, ['polling_interval' => 59]))
            ->assertSessionHasErrors('polling_interval');
        $this->put(route('platform.tenants.fatturapa.update', $a), array_replace($values, ['polling_interval' => 90]))
            ->assertSessionHasErrors('polling_interval');
        $this->put(route('platform.tenants.fatturapa.update', $a), array_replace($values, ['polling_interval' => 120]))
            ->assertSessionHasNoErrors();
        $this->put(route('platform.tenants.fatturapa.key.update', $a), ['api_key' => 'synthetic-key-one'])
            ->assertSessionHasErrors('verified')->assertSessionMissing('_old_input.api_key');
        $this->put(route('platform.tenants.fatturapa.key.update', $a), [
            'api_key' => 'synthetic-key-one', 'verified' => '1',
        ])->assertRedirect(route('platform.index'))->assertSessionHasNoErrors();
        $raw = DB::table('tenant_fatturapa_settings')->where('tenant_id', $a->id)->value('api_key');
        $this->assertNotSame('synthetic-key-one', $raw);
        $this->assertSame('synthetic-key-one', $a->fatturapaSettings()->firstOrFail()->api_key);
        $this->assertArrayNotHasKey('api_key', $a->fatturapaSettings()->firstOrFail()->toArray());
        $audit = DB::table('audit_logs')->where('model_type', TenantFatturapaSettings::class)->get();
        $this->assertNotEmpty($audit);
        $this->assertStringNotContainsString('synthetic-key-one', json_encode($audit, JSON_THROW_ON_ERROR));
        $this->get(route('platform.index'))->assertOk()->assertDontSee('synthetic-key-one');
        $this->put(route('platform.tenants.fatturapa.key.update', $b), [
            'api_key' => 'synthetic-key-one', 'verified' => '1',
        ])->assertSessionHasErrors('api_key')->assertSessionMissing('_old_input.api_key');
        $this->assertNull($b->fatturapaSettings()->firstOrFail()->api_key);
        $this->delete(route('platform.tenants.fatturapa.key.destroy', $a))
            ->assertRedirect(route('platform.index'));
        $this->assertNull($a->fatturapaSettings()->firstOrFail()->api_key);

        auth('platform')->logout();
        $admin = User::factory()->create(['tenant_id' => $b->id]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin, 'web')->put(route('platform.tenants.fatturapa.key.update', $b), [
            'api_key' => 'synthetic-key-two', 'verified' => '1',
        ])->assertRedirect(route('login'));
        $this->put(route('platform.tenants.fatturapa.update', $a), $values)->assertRedirect(route('login'));
        $this->assertNull($b->fatturapaSettings()->firstOrFail()->api_key);
    }

    public function test_polling_provider_failure_is_not_reported_as_success(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->once();
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $this->setKey($tenant, 'synthetic-key-one');
        Http::fake(fn ($request) => str_contains($request->url(), '/Verify/')
            ? Http::response('true', 200, ['Content-Type' => 'application/json'])
            : Http::response([], 503));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Impossibile recuperare il Pool FatturaPA.');
        app(TenantContext::class)->runForJob($tenant->id, fn () => (new PollFatturapaNotifications($tenant->id))->handle());
    }

    public function test_polling_rejects_an_event_without_identifier(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->once();
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $this->setKey($tenant, 'synthetic-key-one');
        Http::fake(fn ($request) => str_contains($request->url(), '/Verify/')
            ? Http::response('true', 200, ['Content-Type' => 'application/json'])
            : Http::response(['value' => [['Name' => 'event-without-id']]]));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Notifica FatturaPA senza identificativo.');
        app(TenantContext::class)->runForJob($tenant->id, fn () => (new PollFatturapaNotifications($tenant->id))->handle());
    }

    public function test_polling_rejects_an_unrecognized_pool_response(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->once();
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $this->setKey($tenant, 'synthetic-key-one');
        Http::fake(fn ($request) => str_contains($request->url(), '/Verify/')
            ? Http::response('true', 200, ['Content-Type' => 'application/json'])
            : Http::response(['unexpected' => 'response']));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Risposta Pool FatturaPA non riconosciuta.');
        app(TenantContext::class)->runForJob($tenant->id, fn () => (new PollFatturapaNotifications($tenant->id))->handle());
    }

    public function test_unverified_discard_notification_requires_review(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->once();
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $this->setKey($tenant, 'synthetic-key-one');
        $tenant->fatturapaSettings()->update(['passive_auto_download' => false]);
        $invoice = app(TenantContext::class)->runForJob($tenant->id, function () {
            $customer = Customer::factory()->create();
            return Invoice::create([
                'customer_id' => $customer->id, 'invoice_date' => now(), 'status' => 'issued',
                'total' => 0, 'fatturapa_key' => 'document-a', 'fatturapa_status' => 'sent',
            ]);
        });
        Http::fake(fn ($request) => str_contains($request->url(), '/Verify/')
            ? Http::response('true', 200, ['Content-Type' => 'application/json'])
            : Http::response(['value' => [[
                'RowKey' => 'document-V-_RC_test', 'Direzione' => 'Vendita',
                'Name' => 'document-a', 'Tipo' => 'Scarto', 'Descrizione' => 'Errore XML',
            ]]]));

        app(TenantContext::class)->runForJob($tenant->id, fn () => (new PollFatturapaNotifications($tenant->id))->handle());
        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id, 'fatturapa_status' => 'needs_review',
        ]);
        $this->assertDatabaseHas('fatturapa_notifications', [
            'tenant_id' => $tenant->id, 'invoice_id' => $invoice->id, 'status' => 'pending',
        ]);
    }

    public function test_unverified_or_discarded_invoice_cannot_be_resent_yet(): void
    {
        foreach (['needs_review', 'discarded'] as $status) {
            $invoice = new Invoice(['fatturapa_key' => 'document-a', 'fatturapa_status' => $status]);
            $this->assertFalse($invoice->canSendToFatturapa());
        }
    }

    public function test_unverified_outgoing_notification_cannot_be_marked_processed(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $notification = app(TenantContext::class)->runForJob($tenant->id, function () {
            $customer = Customer::factory()->create();
            $invoice = Invoice::create([
                'customer_id' => $customer->id, 'invoice_date' => now(), 'status' => 'issued',
                'total' => 0, 'fatturapa_key' => 'document-a', 'fatturapa_status' => 'needs_review',
            ]);

            return FatturapaNotification::create([
                'invoice_id' => $invoice->id, 'fatturapa_notification_id' => 'test-event',
                'notification_type' => 'NotificaScarto', 'status' => 'pending',
                'notification_data' => ['Direzione' => 'Vendita', 'Descrizione' => 'Scarto'],
                'received_at' => now(),
            ]);
        });
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));

        $this->actingAs($user)->post(route('notifications.mark-processed', $notification))
            ->assertRedirect()->assertSessionHas('warning');
        $this->assertDatabaseHas('fatturapa_notifications', ['id' => $notification->id, 'status' => 'pending']);
        $this->assertDatabaseHas('invoices', ['id' => $notification->invoice_id, 'fatturapa_status' => 'needs_review']);
    }

    public function test_paal_cache_is_isolated_by_tenant_and_key_rotation_and_never_used_for_rejected_keys(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        $this->setKey($a, 'synthetic-key-one');
        $this->setKey($b, 'synthetic-key-two');
        config(['fatturapa.http.retries' => 0]);
        $status = 200;
        Http::fake(function ($request) use (&$status) {
            return $status === 200
                ? Http::response(['company' => str_contains($request->url(), 'synthetic-key-one') ? 'A' : 'B'])
                : Http::response([], $status);
        });
        $context = app(TenantContext::class);
        $context->runForJob($a->id, function () use (&$status): void {
            $service = new FatturapaService();
            $this->assertSame('A', $service->getPaalDetailed()['data']['company']);
            $status = 503;
            $this->assertSame('cache', $service->getPaalDetailed()['source']);
            $status = 401;
            $this->assertSame('none', $service->getPaalDetailed()['source']);
        });
        $context->runForJob($b->id, function (): void {
            $this->assertSame('none', (new FatturapaService())->getPaalDetailed()['source']);
        });
        $this->setKey($a, 'synthetic-key-three');
        $status = 503;
        $context->runForJob($a->id, function (): void {
            $this->assertSame('none', (new FatturapaService())->getPaalDetailed()['source']);
        });
    }

    public function test_missing_removed_or_replaced_key_and_context_are_rejected(): void
    {
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        $context = app(TenantContext::class);
        config(['fatturapa.api_key' => 'ignored-global-key']);
        $context->runForJob($a->id, function (): void {
            try {
                new FatturapaService();
                $this->fail('Una chiave globale non deve essere utilizzata.');
            } catch (\Exception $exception) {
                $this->assertStringContainsString('non configurata', $exception->getMessage());
            }
        });
        $this->setKey($a, 'synthetic-key-one');
        $service = $context->runForJob($a->id, fn () => new FatturapaService());
        $context->runForJob($b->id, function () use ($service): void {
            try {
                $service->verify();
                $this->fail('Un servizio non può essere riutilizzato da un altro tenant.');
            } catch (\Illuminate\Auth\Access\AuthorizationException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        });
        $this->setKey($a, 'synthetic-key-two');
        $context->runForJob($a->id, function () use ($service): void {
            try {
                $service->verify();
                $this->fail('Un servizio con una chiave sostituita deve essere rifiutato.');
            } catch (\Exception $exception) {
                $this->assertStringContainsString('rimossa o sostituita', $exception->getMessage());
            }
        });
        $newService = $context->runForJob($a->id, fn () => new FatturapaService());
        $settings = $a->fatturapaSettings()->firstOrFail();
        $settings->api_key = null;
        $settings->key_version = null;
        $settings->save();
        $context->runForJob($a->id, function () use ($newService): void {
            try {
                $newService->verify();
                $this->fail('Un servizio con una chiave rimossa deve essere rifiutato.');
            } catch (\Exception $exception) {
                $this->assertStringContainsString('rimossa o sostituita', $exception->getMessage());
            }
        });
    }

    public function test_verify_rejects_a_provider_response_of_false(): void
    {
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $this->setKey($tenant, 'synthetic-key-one');
        Http::fake(['*' => Http::response('false', 200, ['Content-Type' => 'application/json'])]);
        app(TenantContext::class)->runForJob($tenant->id, function (): void {
            $this->assertFalse((new FatturapaService())->verify());
        });
    }

    public function test_diagnostic_never_exposes_provider_credentials_or_accepts_an_override(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $this->setKey($tenant, 'synthetic-key-one');
        Http::fake(['*' => Http::response([
            'Denominazione' => 'A',
            'Fatele_Api_Key' => 'synthetic-key-one',
            'nested' => ['token' => 'synthetic-token', 'url' => 'https://example.test/data?sig=synthetic-signature'],
        ])]);
        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin);

        $this->get(route('fatturapa.json-test'))->assertOk()
            ->assertJsonPath('Denominazione', 'A')
            ->assertDontSee('synthetic-key-one')
            ->assertDontSee('synthetic-token')
            ->assertDontSee('synthetic-signature');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/AnagraficaGetByApiKey/'));
        $this->withHeader('X-Fatturapa-Api-Key', 'synthetic-key-other')
            ->get(route('fatturapa.json-test'))->assertStatus(422);
    }

    public function test_network_errors_do_not_log_or_return_credentials(): void
    {
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $this->setKey($tenant, 'synthetic-key-one');
        config(['fatturapa.http.retries' => 0]);
        $logs = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs): void {
            $logs[] = [$event->message, $event->context];
        });
        Http::fake(fn () => throw new ConnectionException('synthetic-key-one?sig=synthetic-signature'));
        app(TenantContext::class)->runForJob($tenant->id, function () use (&$logs): void {
            $service = new FatturapaService();
            $this->assertFalse($service->verify());
            $result = $service->getPaalDetailed();
            $this->assertSame('none', $result['source']);
            $captured = json_encode([$result, $logs], JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString('synthetic-key-one', $captured);
            $this->assertStringNotContainsString('synthetic-signature', $captured);
        });
    }

    public function test_passive_download_report_uses_only_the_configured_company_recipient(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        Bus::fake();
        Mail::fake();
        $this->mock(PassiveInvoiceService::class)
            ->shouldReceive('downloadAllReceivedInvoicesReport')->twice()
            ->andReturn(['downloaded_count' => 0]);
        $a = Tenant::create(['name' => 'A', 'status' => 'active']);
        $b = Tenant::create(['name' => 'B', 'status' => 'active']);
        $a->fatturapaSettings()->update(['notifications_enabled' => true, 'notification_email' => 'company-a@example.test']);
        $b->fatturapaSettings()->update(['notifications_enabled' => false, 'notification_email' => 'company-b@example.test']);
        $role = Role::findOrCreate('admin', 'web');
        foreach ([$a, $b] as $tenant) {
            $user = User::factory()->create(['tenant_id' => $tenant->id]);
            $user->assignRole($role);
            $this->actingAs($user)->post(route('passive-invoices.download-all'))
                ->assertRedirect()->assertSessionHas('success');
        }
        Mail::assertSent(PassiveInvoicesDownloadAllReportMail::class, 1);
        Mail::assertSent(PassiveInvoicesDownloadAllReportMail::class, fn ($mail) => $mail->hasTo('company-a@example.test'));
    }

    public function test_simulated_invoice_sending_uses_each_company_key_and_xml(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $this->mock(FatturaXmlPreflightService::class)->shouldReceive('validateInvoice')->twice()->andReturn([]);
        $paths = [];
        $disk = \Mockery::mock();
        $disk->shouldReceive('put')->twice()->andReturnUsing(function ($path) use (&$paths): bool {
            $paths[] = $path;
            return true;
        });
        Storage::shouldReceive('disk')->with('local')->twice()->andReturn($disk);
        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, '/Verify/')) {
                return Http::response('true', 200, ['Content-Type' => 'application/json']);
            }

            if (str_contains($url, '/UploadStart1/')) {
                return Http::response([
                    'Complete' => 'https://blob.example.test/upload',
                    'Name' => str_contains($url, 'synthetic-key-one') ? 'document-a' : 'document-b',
                ]);
            }
            return Http::response([]);
        });

        $tenantIds = [];
        foreach ([['A', 'synthetic-key-one'], ['B', 'synthetic-key-two']] as [$name, $key]) {
            $tenant = Tenant::create(['name' => $name, 'status' => 'active']);
            $tenantIds[] = $tenant->id;
            $tenant->featureSettings()->update(['fatturapa_send' => true]);
            $this->setKey($tenant, $key);
            $invoice = app(TenantContext::class)->runForJob($tenant->id, function () use ($name) {
                $company = CompanySetting::factory()->create(['company_name' => 'Impresa '.$name, 'vat_number' => 'IT12345678901']);
                CompanyAddress::factory()->for($company)->legal()->default()->create();
                $customer = Customer::factory()->create();
                return Invoice::create([
                    'customer_id' => $customer->id, 'invoice_date' => now(), 'status' => 'issued', 'total' => 0,
                ]);
            });
            $admin = User::factory()->create(['tenant_id' => $tenant->id]);
            $admin->assignRole(Role::findOrCreate('admin', 'web'));
            $this->actingAs($admin)->post(route('fatturapa.send', $invoice));
            $this->assertTrue(session()->has('success'), (string) session('error', 'Invio non riuscito.'));
            $this->assertDatabaseHas('invoices', [
                'id' => $invoice->id, 'tenant_id' => $tenant->id, 'fatturapa_status' => 'sent',
                'fatturapa_key' => $name === 'A' ? 'document-a' : 'document-b',
            ]);
        }
        Http::assertSent(fn ($request) => str_contains($request->url(), '/UploadStart1/synthetic-key-one/'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/UploadStart1/synthetic-key-two/'));
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && str_contains($request->body(), 'Impresa A'));
        Http::assertSent(fn ($request) => $request->method() === 'PUT' && str_contains($request->body(), 'Impresa B'));
        $this->assertSame(basename($paths[0]), basename($paths[1]));
        $this->assertStringStartsWith('tenants/'.$tenantIds[0].'/fatturapa/invoices/', $paths[0]);
        $this->assertStringStartsWith('tenants/'.$tenantIds[1].'/fatturapa/invoices/', $paths[1]);
        $this->assertNotSame($paths[0], $paths[1]);
    }

    public function test_passive_download_reports_provider_errors(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        Bus::fake();
        $this->mock(PassiveInvoiceService::class)
            ->shouldReceive('downloadAllReceivedInvoicesReport')->once()
            ->andReturn(['downloaded_count' => 0, 'errors_count' => 1]);
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin)->post(route('passive-invoices.download-all'))
            ->assertRedirect()->assertSessionHas('warning');
    }

    public function test_notification_payload_is_hidden_from_serialization(): void
    {
        $notification = new FatturapaNotification([
            'notification_type' => 'Acquisto',
            'notification_data' => ['Url' => 'https://example.test/document?sig=secret'],
        ]);

        $this->assertArrayNotHasKey('notification_data', $notification->toArray());
        $this->assertStringNotContainsString('secret', $notification->toJson());
    }

    public function test_fatturapa_paths_reject_traversal(): void
    {
        $tenant = Tenant::create(['name' => 'A', 'status' => 'active']);
        $this->expectException(\InvalidArgumentException::class);
        app(TenantContext::class)->runForJob($tenant->id, fn () => TenantFatturapaStorage::path('received', '../other.xml'));
    }

    private function platform(): PlatformAccount
    {
        $account = PlatformAccount::create([
            'name' => 'Piattaforma', 'email' => 'platform@example.test',
            'password' => 'PasswordTest!123', 'is_active' => true,
        ]);
        $account->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));
        return $account;
    }

    private function setKey(Tenant $tenant, string $key): void
    {
        $settings = $tenant->fatturapaSettings()->firstOrFail();
        $settings->api_key = $key;
        $settings->key_version = (string) Str::uuid();
        $settings->save();
    }
}
