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
use App\Models\CreditNote;
use App\Models\FatturapaNotification;
use App\Models\Invoice;
use App\Models\PlatformAccount;
use App\Models\ReceivedInvoice;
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

    public function test_unmatched_outgoing_and_unknown_notifications_are_visible_only_to_platform(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        Http::preventStrayRequests();
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $notifications = app(TenantContext::class)->runForJob($a->id, function () {
            $invoice = Invoice::create([
                'customer_id' => Customer::factory()->create()->id, 'invoice_date' => now(),
                'status' => 'issued', 'total' => 0,
            ]);
            $creditNote = CreditNote::create([
                'customer_id' => $invoice->customer_id, 'credit_note_date' => now(), 'status' => 'issued', 'total' => 0,
            ]);
            $create = fn (string $id, array $data, array $extra = []) => FatturapaNotification::create(array_merge([
                'fatturapa_notification_id' => $id, 'notification_type' => $id,
                'status' => 'pending', 'notification_data' => $data, 'received_at' => now(),
            ], $extra));
            $purchase = $create('purchase', ['Direzione' => 'Acquisto', 'Tipo' => 'Ricezione']);
            $fallback = $create('fallback', ['RowKey' => '20260101000000-A-test']);
            $english = $create('english', ['Direzione' => null, 'Direction' => 'Acquisto']);
            $linked = $create('linked', ['Direzione' => 'Vendita', 'RowKey' => '20260101000000-A-test'], ['invoice_id' => $invoice->id]);
            $linkedNote = $create('linked-note', ['Direzione' => 'Vendita'], ['credit_note_id' => $creditNote->id]);
            $sale = $create('sale-secret', [
                'Direzione' => "\t Vendita \n", 'RowKey' => '20260101000000-A-test',
                'URI' => 'https://example.test/secret?signature=secret',
            ]);
            $unknown = $create('unknown-secret', []);
            $lowercase = $create('lowercase-secret', ['RowKey' => '20260101000000-a-test']);
            $nullTrim = $create('null-trim-secret', ['Direzione' => "\0Vendita\0", 'RowKey' => '20260101000000-A-test']);
            $formFeed = $create('form-feed-secret', ['Direzione' => "\fAcquisto\f", 'RowKey' => '20260101000000-V-test']);
            $metadata = $create('metadata-secret', ['Direzione' => 'Vendita', 'Tipo' => 'MetaDati'], [
                'parent_notification_id' => $purchase->id,
            ]);
            $child = $create('purchase-child', ['Direzione' => 'Acquisto'], [
                'parent_notification_id' => $unknown->id,
            ]);

            return compact('purchase', 'fallback', 'english', 'linked', 'linkedNote', 'sale', 'unknown', 'lowercase', 'nullTrim', 'formFeed', 'metadata', 'child');
        });
        $other = app(TenantContext::class)->runForJob($b->id, fn () => FatturapaNotification::create([
            'fatturapa_notification_id' => 'other-secret', 'notification_type' => 'other-secret',
            'status' => 'pending', 'notification_data' => ['Direzione' => 'Vendita'], 'received_at' => now(),
        ]));
        $admin = User::factory()->create(['tenant_id' => $a->id]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin);

        $this->get(route('notifications.index'))->assertOk()
            ->assertViewHas('notifications', function ($items) use ($notifications) {
                return $items->pluck('id')->sort()->values()->all() === collect([
                    $notifications['purchase']->id, $notifications['fallback']->id, $notifications['linked']->id,
                    $notifications['english']->id, $notifications['linkedNote']->id,
                ])->sort()->values()->all()
                    && $items->firstWhere('id', $notifications['purchase']->id)->purchaseMetadata === null;
            });
        $this->get(route('notifications.show', $notifications['child']))->assertOk()
            ->assertViewHas('notification', fn ($item) => $item->parentNotification === null);
        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['fatturapa_pending_notifications'] === 6)
            ->assertViewHas('pendingNotifications', fn ($items) => $items->count() === 5);
        $this->get(route('passive-invoices.dashboard'))->assertOk()
            ->assertViewHas('stats', fn ($stats) => $stats['pool_passive_pending'] === 1);
        $this->post(route('notifications.mark-processed', $notifications['linked']))
            ->assertSessionHas('warning');
        $this->assertDatabaseHas('fatturapa_notifications', ['id' => $notifications['linked']->id, 'status' => 'pending']);

        foreach ([$notifications['sale'], $notifications['unknown'], $other] as $hidden) {
            foreach (['notifications.show', 'notifications.download-file', 'fatturapa.notification-detail',
                'fatturapa.notifications.download-file', 'passive-invoices.notification-detail'] as $route) {
                $this->get(route($route, $hidden))->assertNotFound();
            }
            foreach (['notifications.fetch-file', 'notifications.mark-processed',
                'notifications.import-received-invoice', 'fatturapa.notifications.fetch-file',
                'fatturapa.notifications.mark-processed'] as $route) {
                $this->post(route($route, $hidden))->assertNotFound();
            }
        }
        $this->get(route('platform.fatturapa.unmatched'))->assertRedirect(route('login'));
        $account = PlatformAccount::create([
            'name' => 'Piattaforma', 'email' => 'platform@example.test',
            'password' => 'PasswordTest!123', 'is_active' => true,
        ]);
        $account->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));
        $this->actingAs($account, 'platform')->get(route('platform.fatturapa.unmatched'))
            ->assertOk()->assertViewHas('notifications', function ($items) use ($notifications, $other) {
                return $items->pluck('id')->sort()->values()->all() === collect([
                    $notifications['sale']->id, $notifications['unknown']->id, $notifications['lowercase']->id,
                    $notifications['nullTrim']->id, $notifications['formFeed']->id, $notifications['metadata']->id, $other->id,
                ])->sort()->values()->all();
            })
            ->assertDontSee('sale-secret')->assertDontSee('signature=secret');
        Http::assertNothingSent();
    }

    public function test_private_fatturapa_downloads_require_the_correct_tenant_path_and_disk(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        $create = function (Tenant $tenant, string $suffix = ''): array {
            return app(TenantContext::class)->runForJob($tenant->id, function () use ($suffix) {
                $customer = Customer::factory()->create();
                $invoice = Invoice::create([
                    'customer_id' => $customer->id, 'invoice_date' => now(), 'status' => 'issued', 'total' => 0,
                ]);
                $creditNote = CreditNote::create([
                    'customer_id' => $customer->id, 'credit_note_date' => now(),
                    'status' => 'issued', 'total' => 0, 'fatturapa_key' => 'note-'.$suffix,
                ]);
                $received = ReceivedInvoice::create([
                    'fatturapa_key' => 'file-test'.$suffix, 'invoice_number' => '1', 'invoice_date' => now(),
                    'supplier_name' => 'Fornitore', 'total' => 0,
                    'xml_file_path' => TenantFatturapaStorage::receivedPath('same.xml', 'file-test'.$suffix),
                    'xml_file_name' => 'same.xml', 'status' => ReceivedInvoice::STATUS_RECEIVED,
                ]);
                $notification = FatturapaNotification::create([
                    'notification_type' => 'test', 'fatturapa_notification_id' => 'file-test'.$suffix,
                    'status' => 'pending', 'notification_data' => ['Direzione' => 'Acquisto'], 'file_name' => 'same.xml',
                ]);
                $invoice->update(['fatturapa_xml_path' => TenantFatturapaStorage::documentPath('invoices', 'same.xml', $invoice)]);
                $creditNote->update([
                    'fatturapa_xml_path' => TenantFatturapaStorage::documentPath('credit-notes', 'same.xml', $creditNote),
                    'fatturapa_receipt_path' => TenantFatturapaStorage::documentPath('receipts', 'same.xml', $creditNote),
                ]);
                $notification->update(['file_path' => TenantFatturapaStorage::documentPath('pool', 'same.xml', $notification)]);
                return [
                    $invoice, $received, $notification, $creditNote,
                ];
            });
        };
        [$invoiceA, $receivedA, $notificationA, $noteA] = $create($a);
        [$invoiceB, $receivedB, $notificationB, $noteB] = $create($b);
        [$invoiceOther, $receivedOther, $notificationOther, $noteOther] = $create($a, '-other');
        $file = tmpfile();
        $this->assertNotFalse($file);
        fwrite($file, 'contenuto sintetico');
        $filePath = stream_get_meta_data($file)['uri'];
        $disk = \Mockery::mock();
        $disk->shouldReceive('exists')->andReturn(true);
        $disk->shouldReceive('path')->andReturn($filePath);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        $admin = User::factory()->create(['tenant_id' => $a->id]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $this->actingAs($admin);
        foreach ([
            ['fatturapa.download-xml', $invoiceA, $invoiceB],
            ['passive-invoices.download-xml', $receivedA, $receivedB],
            ['notifications.download-file', $notificationA, $notificationB],
            ['fatturapa.credit-notes.download-xml', $noteA, $noteB],
            ['fatturapa.credit-notes.download-receipt', $noteA, $noteB],
        ] as [$route, $own, $other]) {
            $this->get(route($route, $own))->assertOk()->assertDownload();
            $this->get(route($route, $other))->assertNotFound();
        }

        DB::table('invoices')->where('id', $invoiceA->id)->update(['fatturapa_xml_path' => $invoiceB->fatturapa_xml_path]);
        DB::table('received_invoices')->where('id', $receivedA->id)->update(['xml_file_path' => $receivedB->xml_file_path]);
        DB::table('fatturapa_notifications')->where('id', $notificationA->id)->update(['file_path' => $notificationB->file_path]);
        DB::table('credit_notes')->where('id', $noteA->id)->update([
            'fatturapa_xml_path' => $noteB->fatturapa_xml_path, 'fatturapa_receipt_path' => $noteB->fatturapa_receipt_path,
        ]);
        $this->get(route('fatturapa.download-xml', $invoiceA))->assertForbidden();
        $this->get(route('passive-invoices.download-xml', $receivedA))->assertForbidden();
        $this->get(route('notifications.download-file', $notificationA))->assertForbidden();
        $this->get(route('fatturapa.credit-notes.download-xml', $noteA))->assertForbidden();
        $this->get(route('fatturapa.credit-notes.download-receipt', $noteA))->assertForbidden();
        DB::table('invoices')->where('id', $invoiceA->id)->update(['fatturapa_xml_path' => $invoiceOther->fatturapa_xml_path]);
        DB::table('received_invoices')->where('id', $receivedA->id)->update(['xml_file_path' => $receivedOther->xml_file_path]);
        DB::table('fatturapa_notifications')->where('id', $notificationA->id)->update(['file_path' => $notificationOther->file_path]);
        DB::table('credit_notes')->where('id', $noteA->id)->update([
            'fatturapa_xml_path' => $noteOther->fatturapa_xml_path, 'fatturapa_receipt_path' => $noteOther->fatturapa_receipt_path,
        ]);
        $this->get(route('fatturapa.download-xml', $invoiceA))->assertForbidden();
        $this->get(route('passive-invoices.download-xml', $receivedA))->assertForbidden();
        $this->get(route('notifications.download-file', $notificationA))->assertForbidden();
        $this->get(route('fatturapa.credit-notes.download-xml', $noteA))->assertForbidden();
        $this->get(route('fatturapa.credit-notes.download-receipt', $noteA))->assertForbidden();
        app(TenantContext::class)->runForJob($a->id, function () use ($receivedA, $notificationA): void {
            $service = new PassiveInvoiceService();
            try {
                $service->downloadXmlFile($receivedA->fresh());
                $this->fail('Il servizio non deve leggere file di un’altra azienda.');
            } catch (\Illuminate\Auth\Access\AuthorizationException) {
                $this->assertTrue(true);
            }
            $notification = $notificationA->fresh();
            $notification->notification_data = ['Direzione' => 'Acquisto', 'Tipo' => 'Ricezione', 'Name' => 'missing-test'];
            try {
                $service->importReceivedInvoiceFromPoolNotification($notification);
                $this->fail('L’importazione non deve leggere file di un’altra azienda.');
            } catch (\Illuminate\Auth\Access\AuthorizationException) {
                $this->assertTrue(true);
            }
        });
        DB::table('invoices')->where('id', $invoiceA->id)->update([
            'fatturapa_xml_path' => 'tenants/'.$a->id.'/fatturapa/invoices/../received/same.xml',
        ]);
        $this->get(route('fatturapa.download-xml', $invoiceA))->assertForbidden();
        fclose($file);
    }

    public function test_pool_files_with_the_same_name_are_stored_per_notification(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $tenant = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $this->setKey($tenant, 'synthetic-key');
        $notifications = app(TenantContext::class)->runForJob($tenant->id, function () {
            return collect(['one', 'two', 'failed'])->map(fn ($id) => FatturapaNotification::create([
                'notification_type' => 'test', 'fatturapa_notification_id' => $id,
                'status' => 'pending', 'file_name' => 'same.xml',
                'notification_data' => ['Direzione' => 'Acquisto', 'URI' => 'https://blob.example.test/'.$id],
            ]));
        });
        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $admin->assignRole(Role::findOrCreate('admin', 'web'));
        $writes = [];
        $disk = \Mockery::mock();
        $disk->shouldReceive('path')->with('')->andReturn(storage_path('app/private'));
        $disk->shouldReceive('exists')->times(3)->andReturn(false);
        $disk->shouldReceive('put')->times(3)->andReturnUsing(function ($path, $content) use (&$writes) {
            if ($content === 'fallito') {
                return false;
            }
            $writes[$path] = $content;
            return true;
        });
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        Http::fake(fn ($request) => Http::response(match (true) {
            str_ends_with($request->url(), '/one') => 'primo',
            str_ends_with($request->url(), '/two') => 'secondo',
            default => 'fallito',
        }));

        foreach ($notifications->take(2) as $notification) {
            $this->actingAs($admin)->post(route('notifications.fetch-file', $notification))
                ->assertSessionHas('success');
        }
        $paths = $notifications->map(fn ($notification) => $notification->fresh()->file_path)->all();
        $this->assertNotSame($paths[0], $paths[1]);
        $this->assertSame('primo', $writes[$paths[0]]);
        $this->assertSame('secondo', $writes[$paths[1]]);
        $this->post(route('notifications.fetch-file', $notifications[2]))->assertSessionHas('error');
        $this->assertNull($notifications[2]->fresh()->file_path);
    }

    public function test_received_invoice_files_with_the_same_name_are_separated_by_invoice_key(): void
    {
        $tenant = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings()->update(['accounting' => false]);
        $xml = '<FatturaElettronica><DatiGeneraliDocumento><Numero>1</Numero><Data>2026-01-01</Data></DatiGeneraliDocumento></FatturaElettronica>';
        $file = tmpfile();
        $this->assertNotFalse($file);
        fwrite($file, $xml);
        $writes = [];
        $disk = \Mockery::mock();
        $disk->shouldReceive('exists')->andReturn(true);
        $disk->shouldReceive('path')->with('')->andReturn(storage_path('app/private'));
        $disk->shouldReceive('path')->with(\Mockery::not(''))->twice()->andReturn(stream_get_meta_data($file)['uri']);
        $disk->shouldReceive('put')->twice()->andReturnUsing(function ($path, $content) use (&$writes) {
            $writes[$path] = $content;
            return true;
        });
        $disk->shouldReceive('get')->twice()->andReturn($xml);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        Http::fake();

        app(TenantContext::class)->runForJob($tenant->id, function () use (&$writes, $xml): void {
            $service = new PassiveInvoiceService();
            $paths = [];
            foreach (['key-one', 'key-two'] as $key) {
                $notification = FatturapaNotification::create([
                    'notification_type' => 'Ricezione', 'fatturapa_notification_id' => $key,
                    'status' => 'pending', 'file_name' => 'same.xml',
                    'notification_data' => ['Direzione' => 'Acquisto', 'Tipo' => 'Ricezione', 'IdentificativoSdI' => $key],
                ]);
                $notification->update(['file_path' => TenantFatturapaStorage::documentPath('pool', 'same.xml', $notification)]);
                $invoice = $service->importReceivedInvoiceFromPoolNotification($notification);
                $paths[] = $invoice->xml_file_path;
                $this->assertSame($xml, $service->downloadXmlFile($invoice));
            }
            $this->assertNotSame($paths[0], $paths[1]);
            $this->assertSame($xml, $writes[$paths[0]]);
            $this->assertSame($xml, $writes[$paths[1]]);
        });
        Http::assertNothingSent();
        fclose($file);
    }

    public function test_cli_simulation_never_sends_and_requires_a_confirmed_invoice_in_the_selected_tenant(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->times(5);
        $this->mock(FatturaXmlPreflightService::class)->shouldReceive('validateInvoice')->twice()->andReturn([]);
        Http::fake();
        $disk = \Mockery::mock();
        $disk->shouldReceive('path')->with('')->andReturn(storage_path('app/private'));
        $disk->shouldReceive('put')->twice()->andReturn(true);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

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
            $tenant->fatturapaSettings()->update(['passive_archive_days' => 0]);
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

    public function test_daily_passive_archiving_uses_tenant_settings_and_rechecks_before_running(): void
    {
        $queueName = 'passive-archive-'.Str::uuid();
        config([
            'app.timezone' => 'Europe/Rome',
            'queue.default' => 'database',
            'queue.connections.database.queue' => $queueName,
            'queue.connections.database.retry_after' => 360,
        ]);
        Http::fake();
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        foreach ([$a, $b] as $tenant) {
            $tenant->featureSettings()->update(['fatturapa_send' => false, 'agenda' => false, 'assistance' => false]);
            $tenant->fatturapaSettings()->update(['polling_enabled' => false, 'passive_enabled' => true]);
        }
        $a->fatturapaSettings()->update(['passive_archive_days' => 30]);
        $b->fatturapaSettings()->update(['passive_archive_days' => 60]);
        $create = function (Tenant $tenant, string $key, int $days, string $status = ReceivedInvoice::STATUS_PROCESSED) {
            return app(TenantContext::class)->runForJob($tenant->id, fn () => ReceivedInvoice::create([
                'fatturapa_key' => $key, 'invoice_number' => $key, 'invoice_date' => now()->subDays($days),
                'supplier_name' => 'Fornitore Test', 'total' => 100,
                'xml_file_path' => 'fatturapa/test.xml', 'xml_file_name' => 'test.xml',
                'status' => $status, 'processed_at' => now()->subDays($days),
            ]));
        };
        $oldA = $create($a, 'ARCH-A-OLD', 40);
        $newA = $create($a, 'ARCH-A-NEW', 20);
        $unprocessed = $create($a, 'ARCH-A-RECEIVED', 100, ReceivedInvoice::STATUS_RECEIVED);
        $oldB = $create($b, 'ARCH-B-OLD', 80);
        $newB = $create($b, 'ARCH-B-NEW', 40);
        $first = Carbon::parse('2026-12-03 00:00:00', 'Europe/Rome');
        $dispatcher = app(TenantAutomationDispatcher::class);
        $this->assertSame(1, $dispatcher->dispatchForTenant($a, $first));
        $this->assertSame(1, $dispatcher->dispatchForTenant($b, $first));
        $this->assertSame(0, $dispatcher->dispatchForTenant($a, $first->copy()->addHour()));

        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->times(5);
        $queue = \Illuminate\Support\Facades\Queue::connection('database');
        $queue->pop($queueName)->fire();
        $queue->pop($queueName)->fire();
        $this->assertDatabaseHas('received_invoices', ['id' => $oldA->id, 'status' => ReceivedInvoice::STATUS_ARCHIVED]);
        $this->assertDatabaseHas('received_invoices', ['id' => $oldB->id, 'status' => ReceivedInvoice::STATUS_ARCHIVED]);
        $this->assertDatabaseHas('received_invoices', ['id' => $newA->id, 'status' => ReceivedInvoice::STATUS_PROCESSED]);
        $this->assertDatabaseHas('received_invoices', ['id' => $newB->id, 'status' => ReceivedInvoice::STATUS_PROCESSED]);
        $this->assertDatabaseHas('received_invoices', ['id' => $unprocessed->id, 'status' => ReceivedInvoice::STATUS_RECEIVED]);
        $this->assertSame(0, $dispatcher->dispatchForTenant($a, $first->copy()->addHours(2)));
        $this->assertSame(1, $dispatcher->dispatchForTenant($a, $first->copy()->addDay()));
        $a->fatturapaSettings()->update(['passive_archive_days' => 0]);
        $queue->pop($queueName)->fire();
        $this->assertDatabaseHas('received_invoices', ['id' => $newA->id, 'status' => ReceivedInvoice::STATUS_PROCESSED]);
        $this->assertDatabaseHas('tenant_automation_schedules', [
            'tenant_id' => $a->id, 'automation' => 'passive-archive', 'pending_token' => null,
        ]);
        $this->assertSame(0, $dispatcher->dispatchForTenant($a, $first->copy()->addDays(2)));
        $b->fatturapaSettings()->update(['passive_enabled' => false]);
        $this->assertSame(0, $dispatcher->dispatchForTenant($b, $first->copy()->addDays(2)));
        Http::assertNothingSent();
        $this->assertFalse(app(TenantContext::class)->isResolved());
    }

    public function test_failed_passive_archiving_keeps_schedule_pending_for_platform_review(): void
    {
        $queueName = 'passive-archive-'.Str::uuid();
        config([
            'queue.default' => 'database',
            'queue.connections.database.queue' => $queueName,
            'queue.connections.database.retry_after' => 360,
        ]);
        $tenant = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $tenant->featureSettings()->update(['agenda' => false, 'assistance' => false]);
        $tenant->fatturapaSettings()->update(['polling_enabled' => false, 'passive_archive_days' => 30]);
        $invoice = app(TenantContext::class)->runForJob($tenant->id, fn () => ReceivedInvoice::create([
            'fatturapa_key' => 'ARCH-FAIL', 'invoice_number' => 'FAIL', 'invoice_date' => now()->subDays(100),
            'supplier_name' => 'Fornitore Test', 'total' => 100,
            'xml_file_path' => 'fatturapa/test.xml', 'xml_file_name' => 'test.xml',
            'status' => ReceivedInvoice::STATUS_PROCESSED, 'processed_at' => now()->subDays(100),
        ]));
        ReceivedInvoice::updating(function (ReceivedInvoice $candidate) use ($invoice): void {
            if ($candidate->is($invoice) && $candidate->status === ReceivedInvoice::STATUS_ARCHIVED) {
                throw new \RuntimeException('Errore di prova.');
            }
        });
        $this->assertSame(1, app(TenantAutomationDispatcher::class)->dispatchForTenant($tenant, now()));
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->twice();
        $job = \Illuminate\Support\Facades\Queue::connection('database')->pop($queueName);
        try {
            $job->fire();
            $this->fail('Il job deve propagare il fallimento.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Archiviazione fatture passive incompleta', $exception->getMessage());
        }
        $this->assertDatabaseHas('received_invoices', ['id' => $invoice->id, 'status' => ReceivedInvoice::STATUS_PROCESSED]);
        $this->assertNotNull(DB::table('tenant_automation_schedules')
            ->where('tenant_id', $tenant->id)->where('automation', 'passive-archive')->value('pending_token'));
        $this->assertFalse(app(TenantContext::class)->isResolved());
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
            ->assertRedirect(route('platform.tenants.show', $a))->assertSessionHasNoErrors();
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
        ])->assertRedirect(route('platform.tenants.show', $a))->assertSessionHasNoErrors();
        $raw = DB::table('tenant_fatturapa_settings')->where('tenant_id', $a->id)->value('api_key');
        $this->assertNotSame('synthetic-key-one', $raw);
        $this->assertSame('synthetic-key-one', $a->fatturapaSettings()->firstOrFail()->api_key);
        $this->assertArrayNotHasKey('api_key', $a->fatturapaSettings()->firstOrFail()->toArray());
        $audit = DB::table('audit_logs')->where('model_type', TenantFatturapaSettings::class)->get();
        $this->assertNotEmpty($audit);
        $this->assertStringNotContainsString('synthetic-key-one', json_encode($audit, JSON_THROW_ON_ERROR));
        $this->get(route('platform.index'))->assertOk()->assertDontSee('synthetic-key-one');
        $this->get(route('platform.tenants.show', $a))->assertOk()->assertDontSee('synthetic-key-one');
        $this->put(route('platform.tenants.fatturapa.key.update', $b), [
            'api_key' => 'synthetic-key-one', 'verified' => '1',
        ])->assertSessionHasErrors('api_key')->assertSessionMissing('_old_input.api_key');
        $this->assertNull($b->fatturapaSettings()->firstOrFail()->api_key);
        $this->delete(route('platform.tenants.fatturapa.key.destroy', $a))
            ->assertRedirect(route('platform.tenants.show', $a));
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

    public function test_polling_still_deduplicates_platform_only_notifications_per_tenant(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->times(3);
        $a = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'B', 'status' => Tenant::STATUS_ACTIVE]);
        foreach ([$a, $b] as $tenant) {
            $this->setKey($tenant, 'synthetic-key-'.$tenant->id);
            $tenant->fatturapaSettings()->update(['passive_auto_download' => false]);
        }
        Http::fake(fn ($request) => str_contains($request->url(), '/Verify/')
            ? Http::response('true', 200, ['Content-Type' => 'application/json'])
            : Http::response(['value' => [[
                'RowKey' => '20260101000000-V-test', 'Direzione' => 'Vendita', 'Tipo' => 'Notifica',
            ]]]));

        foreach ([$a, $a, $b] as $tenant) {
            app(TenantContext::class)->runForJob($tenant->id, fn () => (new PollFatturapaNotifications($tenant->id))->handle());
        }
        foreach ([$a, $b] as $tenant) {
            app(TenantContext::class)->runForJob($tenant->id, function () {
                $this->assertSame(1, FatturapaNotification::count());
                $this->assertSame(0, FatturapaNotification::visibleToBusiness()->count());
                $this->assertSame(1, FatturapaNotification::platformReview()->count());
            });
        }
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

    public function test_pool_failures_do_not_expose_exception_contents(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        Http::preventStrayRequests();
        $tenant = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $notification = app(TenantContext::class)->runForJob($tenant->id, fn () => FatturapaNotification::create([
            'notification_type' => 'Ricezione', 'fatturapa_notification_id' => 'test',
            'status' => 'pending', 'file_name' => 'test.xml',
            'notification_data' => ['Direzione' => 'Acquisto', 'Tipo' => 'Ricezione', 'URI' => 'https://example.test/secret?sig=synthetic-secret'],
        ]));
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $logs = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs): void {
            $logs[] = [$event->message, $event->context];
        });
        $disk = \Mockery::mock();
        $disk->shouldReceive('path')->with('')->andReturn(storage_path('app/private'));
        $disk->shouldReceive('exists')->once()->andThrow(new \RuntimeException('synthetic-secret'));
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        $this->mock(PassiveInvoiceService::class)
            ->shouldReceive('importReceivedInvoiceFromPoolNotification')->once()
            ->andThrow(new \RuntimeException('synthetic-secret'));

        $this->actingAs($user)->post(route('notifications.fetch-file', $notification))
            ->assertSessionHas('error', 'Errore durante il download del file della notifica.');
        $this->post(route('notifications.import-received-invoice', $notification))
            ->assertSessionHas('error', 'Importazione della fattura passiva fallita.');
        $this->assertStringNotContainsString('synthetic-secret', json_encode($logs, JSON_THROW_ON_ERROR));
        Http::assertNothingSent();
    }

    public function test_failed_pool_job_does_not_log_private_url_paths_or_tokens(): void
    {
        $this->mock(TenantTransitionLock::class)->shouldReceive('checkBusinessOperation')->once();
        $tenant = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        $this->setKey($tenant, 'synthetic-key-one');
        app(TenantContext::class)->runForJob($tenant->id, fn () => FatturapaNotification::create([
            'notification_type' => 'Ricezione', 'fatturapa_notification_id' => 'test',
            'status' => 'pending', 'file_name' => 'test.xml', 'received_at' => now(),
            'notification_data' => [
                'Direzione' => 'Acquisto', 'URI' => 'https://example.test/synthetic-private-path?sig=synthetic-secret',
            ],
        ]));
        $logs = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs): void {
            $logs[] = [$event->message, $event->context];
        });
        $disk = \Mockery::mock();
        $disk->shouldReceive('path')->with('')->andReturn(storage_path('app/private'));
        $disk->shouldReceive('exists')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
        Http::fake(['*' => Http::response('', 404)]);

        try {
            app(TenantContext::class)->runForJob($tenant->id, fn () => (new DownloadPoolNotificationFiles($tenant->id))->handle());
            $this->fail('Il download fallito deve essere segnalato.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Download file Pool incompleto.', $exception->getMessage());
        }
        $captured = json_encode($logs, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('synthetic-private-path', $captured);
        $this->assertStringNotContainsString('synthetic-secret', $captured);
    }

    public function test_passive_xml_temporary_file_is_removed_when_process_cannot_start(): void
    {
        $token = tempnam(sys_get_temp_dir(), 'tenant-xml-test-');
        $this->assertNotFalse($token);
        $directory = $token.'-tmp';
        try {
            $this->assertTrue(mkdir($directory, 0700));
            $code = <<<'PHP'
                require $argv[1];
                try {
                    $method = new ReflectionMethod(App\Services\PassiveInvoiceService::class, 'extractXmlFromP7mFile');
                    $method->invoke(new App\Services\PassiveInvoiceService(), $argv[2]);
                } catch (Symfony\Component\Process\Exception\LogicException $exception) {
                    echo sys_get_temp_dir();
                    exit(0);
                }
                exit(1);
                PHP;
            $process = new \Symfony\Component\Process\Process([
                PHP_BINARY, '-d', 'disable_functions=proc_open', '-r', $code,
                base_path('vendor/autoload.php'), $directory.'/input.p7m',
            ], base_path(), ['TMPDIR' => $directory]);
            $process->run();
            $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
            $this->assertSame($directory, $process->getOutput());
            $this->assertSame(['.', '..'], scandir($directory));
        } finally {
            if (is_dir($directory)) {
                foreach (scandir($directory) as $entry) {
                    if (str_starts_with($entry, 'fp_xml_') && is_file($directory.'/'.$entry)) {
                        unlink($directory.'/'.$entry);
                    }
                }
                rmdir($directory);
            }
            unlink($token);
        }
    }

    public function test_pool_conversion_surfaces_temporary_file_cleanup_failures(): void
    {
        $token = tempnam(sys_get_temp_dir(), 'tenant-pool-test-');
        $this->assertNotFalse($token);
        $directory = $token.'-tmp';
        $tenant = Tenant::create(['name' => 'A', 'status' => Tenant::STATUS_ACTIVE]);
        try {
            $this->assertTrue(mkdir($directory, 0700));
            $input = $directory.'/input.p7m';
            $output = $directory.'/output.xml';
            $this->assertNotFalse(file_put_contents($input, 'not a signed XML'));
            $disk = \Mockery::mock();
            $disk->shouldReceive('path')->with('')->andReturn($directory);
            $disk->shouldReceive('path')->with('input.p7m')->andReturn($input);
            $disk->shouldReceive('path')->with(\Mockery::pattern('/\\/tmp\\/pool_extract_/'))->andReturn($output);
            $disk->shouldReceive('exists')->andReturn(true);
            $disk->shouldReceive('makeDirectory')->andReturn(true);
            $disk->shouldReceive('delete')->twice()->andReturn(false);
            Storage::shouldReceive('disk')->with('local')->andReturn($disk);

            app(TenantContext::class)->runForJob($tenant->id, function () use ($tenant): void {
                foreach ([new \App\Http\Controllers\NotificationsController(), new DownloadPoolNotificationFiles($tenant->id)] as $worker) {
                    try {
                        (new \ReflectionMethod($worker, 'tryConvertStoredP7mToXml'))->invoke($worker, 'input.p7m', 'output.xml');
                        $this->fail('Il file temporaneo non eliminato deve essere segnalato.');
                    } catch (\RuntimeException $exception) {
                        $this->assertSame('Impossibile eliminare il file temporaneo XML.', $exception->getMessage());
                    }
                }
            });
        } finally {
            foreach ([$directory.'/input.p7m', $directory.'/output.xml'] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
            unlink($token);
        }
    }

    public function test_passive_download_report_uses_only_the_configured_company_recipient(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        Bus::fake();
        Mail::fake();
        $logs = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logs): void {
            $logs[] = [$event->message, $event->context];
        });
        $this->mock(PassiveInvoiceService::class)
            ->shouldReceive('downloadAllReceivedInvoicesReport')->twice()
            ->andReturn(['downloaded_count' => 0, 'downloaded' => [['supplier_name' => 'synthetic-private-supplier']]]);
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
        \Illuminate\Support\Facades\Log::info('Evento successivo indipendente');
        $last = collect($logs)->last(fn ($entry) => $entry[0] === 'Evento successivo indipendente');
        $this->assertArrayNotHasKey('correlation_id', $last[1]);
        $this->assertArrayNotHasKey('action', $last[1]);
        $this->assertStringNotContainsString('synthetic-private-supplier', json_encode($logs, JSON_THROW_ON_ERROR));
    }

    public function test_simulated_invoice_sending_uses_each_company_key_and_xml(): void
    {
        $this->withoutMiddleware(BlockBusinessDuringTransition::class);
        $this->mock(FatturaXmlPreflightService::class)->shouldReceive('validateInvoice')->twice()->andReturn([]);
        $paths = [];
        $disk = \Mockery::mock();
        $disk->shouldReceive('path')->with('')->andReturn(storage_path('app/private'));
        $disk->shouldReceive('put')->twice()->andReturnUsing(function ($path) use (&$paths): bool {
            $paths[] = $path;
            return true;
        });
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);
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
