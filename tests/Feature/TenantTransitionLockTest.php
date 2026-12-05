<?php

namespace Tests\Feature;

use App\Jobs\ArchiveOldReceivedInvoices;
use App\Jobs\DownloadPoolNotificationFiles;
use App\Jobs\DownloadReceivedInvoices;
use App\Jobs\PollFatturapaNotifications;
use App\Jobs\ProcessReceivedInvoices;
use App\Http\Controllers\CronController;
use App\Models\Customer;
use App\Models\PlatformAccount;
use App\Models\Tenant;
use App\Models\User;
use App\Services\TenantContext;
use App\Support\TenantTransitionLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TenantTransitionLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_requests_are_blocked_before_binding_even_for_existing_accounts(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/products/999999999')->assertStatus(503);
        $this->post('/products', [])->assertStatus(503);
        $this->get('/storage/private-document.pdf')->assertStatus(503);
        $this->get('/cron/schedule')->assertStatus(503);
    }

    public function test_audit_retention_is_blocked_during_transition(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(TenantTransitionLock::MESSAGE);
        app(\App\Console\Commands\PruneExpiredAuditLogs::class)->handle();
    }

    public function test_cron_requires_https_and_token_header(): void
    {
        config(['cron.token' => 'cron-test-token']);
        $controller = new CronController();
        $kernel = \Mockery::mock(Kernel::class);
        $kernel->shouldReceive('call')->once()->with('schedule:run', ['--no-interaction' => true])->andReturn(0);
        $kernel->shouldReceive('output')->once()->andReturn('');

        foreach ([
            Request::create('https://localhost/cron/schedule?token=cron-test-token'),
            Request::create('http://localhost/cron/schedule', 'GET', [], [], [], [
                'HTTP_X_CRON_TOKEN' => 'cron-test-token',
                'HTTP_X_FORWARDED_PROTO' => 'https',
            ]),
        ] as $request) {
            try {
                $controller->schedule($request, $kernel);
                $this->fail('La richiesta cron non deve essere autorizzata.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }

        $request = Request::create('https://localhost/cron/schedule', 'GET', [], [], [], [
            'HTTP_X_CRON_TOKEN' => 'cron-test-token',
        ]);
        $this->assertSame(200, $controller->schedule($request, $kernel)->getStatusCode());
    }

    public function test_standalone_fatturapa_endpoint_is_blocked_even_with_valid_cron_token(): void
    {
        $process = new Process([
            PHP_BINARY, '-r',
            '$_SERVER["HTTPS"] = "on"; $_SERVER["HTTP_X_CRON_TOKEN"] = "transition-test-token"; '
            .'register_shutdown_function(function () { echo "\nHTTP ".http_response_code(); }); '
            .'require "public/fatturapa-json.php";',
        ], base_path(), [
            'APP_ENV' => 'testing',
            'CRON_HTTP_TOKEN' => 'transition-test-token',
            'FATTURAPA_API_KEY' => '',
        ]);
        $process->mustRun();

        $this->assertStringContainsString(TenantTransitionLock::MESSAGE, $process->getOutput());
        $this->assertStringContainsString('HTTP 503', $process->getOutput());
    }

    public function test_health_and_login_page_remain_available_but_login_submission_is_blocked(): void
    {
        $this->get('/up')->assertOk();
        $this->get('/login')->assertOk();
        $this->post('/login', [])->assertStatus(503);
        $this->post('/wo/login', [])->assertStatus(503);
        $this->post('/sa/login', [])->assertStatus(503);
    }

    public function test_local_browser_mode_allows_local_flows_and_keeps_tenants_separate(): void
    {
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        $this->app['env'] = 'local';
        config([
            'local_browser_test.enabled' => true,
            'local_browser_test.database' => DB::connection()->getDatabaseName(),
            'mail.default' => 'array',
        ]);
        $a = Tenant::create(['name' => 'Azienda A', 'status' => Tenant::STATUS_ACTIVE]);
        $b = Tenant::create(['name' => 'Azienda B', 'status' => Tenant::STATUS_ACTIVE]);
        $a->featureSettings()->update(['accounting' => true]);
        config(['audit.db_connection' => DB::getDefaultConnection()]);
        $product = app(TenantContext::class)->runForJob($a->id, function () use ($a) {
            \App\Models\CompanySetting::create(['company_name' => $a->name, 'is_active' => true]);
            $this->seed([\Database\Seeders\SmallBusinessChartOfAccountsSeeder::class, \Database\Seeders\PaymentMethodSeeder::class]);
            $category = \App\Models\ProductCategory::create(['name' => 'Prodotti demo']);

            return \App\Models\Product::factory()->create(['category_id' => $category->id, 'vat_rate' => 22]);
        });
        $customerA = app(TenantContext::class)->runForJob($a->id, fn () => Customer::factory()->create());
        $customerB = app(TenantContext::class)->runForJob($b->id, fn () => Customer::factory()->create());
        $user = User::factory()->create(['tenant_id' => $a->id, 'password' => 'PasswordTest!123', 'is_active' => true]);
        $user->assignRole(Role::findOrCreate('admin', 'web'));
        $platform = PlatformAccount::create([
            'name' => 'Piattaforma', 'email' => 'local-platform@example.test',
            'password' => 'PasswordTest!123', 'is_active' => true,
        ]);
        $platform->assignRole(Role::findOrCreate(PlatformAccount::ROLE_ADMIN, 'platform'));

        $this->post('/login', ['email' => $platform->email, 'password' => 'PasswordTest!123'])
            ->assertRedirect(route('platform.index'));
        $this->get(route('platform.tenants.show', $a))->assertOk()->assertSee('Test locale');
        $this->put(route('platform.tenants.features.update', $a), [
            'features_present' => 1, 'features' => ['accounting', 'agenda'],
        ])->assertRedirect(route('platform.tenants.show', $a))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('tenant_features', ['tenant_id' => $a->id, 'accounting' => 1, 'workorder' => 0]);
        $this->post(route('platform.logout'))->assertRedirect(route('login'));
        \Illuminate\Support\Facades\Auth::shouldUse('web');
        $this->post('/login', ['email' => $user->email, 'password' => 'PasswordTest!123'])
            ->assertRedirect(route('dashboard'));
        $this->get(route('quotes.create'))->assertOk();
        $this->post(route('quotes.store'), [
            'customer_name' => $customerA->company_name, 'quote_date' => '2026-03-01',
            'status' => 'draft', 'total' => 0, 'items' => [],
        ])->assertRedirect(route('quotes.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('quotes', ['tenant_id' => $a->id, 'customer_id' => $customerA->id]);
        $this->get(route('invoices.create'))->assertOk();
        $this->post(route('invoices.store'), [
            'customer_name' => $customerA->company_name, 'invoice_date' => '2026-03-01',
            'status' => 'draft', 'total' => 0, 'items' => [],
        ])->assertRedirect(route('invoices.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoices', ['tenant_id' => $a->id, 'customer_id' => $customerA->id]);
        $invoiceId = DB::table('invoices')->where('tenant_id', $a->id)->where('customer_id', $customerA->id)->value('id');
        $this->post(route('invoices.store'), [
            'customer_name' => $customerA->company_name, 'invoice_date' => '2026-03-01',
            'status' => 'issued', 'total' => 122,
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'price' => 100, 'vat_rate' => 22, 'subtotal' => 100]],
        ])->assertRedirect(route('invoices.index'))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('invoices', ['tenant_id' => $a->id, 'customer_id' => $customerA->id, 'status' => 'issued']);
        $this->post(route('quotes.store'), [
            'customer_name' => $customerB->company_name, 'quote_date' => '2026-03-01',
            'status' => 'draft', 'total' => 0, 'items' => [],
        ])->assertSessionHasErrors('customer_name');
        $this->assertDatabaseMissing('quotes', ['tenant_id' => $a->id, 'customer_id' => $customerB->id]);
        $this->get('/fatturapa/json-test')->assertStatus(503);
        $this->post('/fatturapa/send/1')->assertStatus(503);
        $this->post('/quotes/999999999/send-pdf-email')->assertNotFound();
        $this->get('/cron/schedule')->assertStatus(503);
        $this->delete('/quotes/999999999')->assertNotFound();

        config(['mail.default' => 'smtp']);
        $this->get('/dashboard')->assertStatus(503);
        config(['mail.default' => 'array', 'local_browser_test.database' => 'another_database']);
        $this->get('/dashboard')->assertStatus(503);
        config(['local_browser_test.database' => DB::connection()->getDatabaseName()]);
        config(['database.connections.mysql.url' => 'mysql://localhost/another_database']);
        $this->get('/dashboard')->assertStatus(503);
        config(['database.connections.mysql.url' => null, 'mail.mailers.array.transport' => 'smtp']);
        $this->get('/dashboard')->assertStatus(503);
        config(['mail.mailers.array.transport' => 'array']);
        config([
            'mail.default' => 'local_test',
            'local_browser_test.mail_recipient' => 'local-test@example.test',
        ]);
        $this->get('/dashboard')->assertOk();
        config(['mail.mailers.local_test.host' => 'smtp.example.test']);
        $this->get('/dashboard')->assertStatus(503);
        config(['mail.mailers.local_test.host' => '127.0.0.1', 'local_browser_test.mail_recipient' => null]);
        $this->get('/dashboard')->assertStatus(503);
        config(['mail.default' => 'array']);
        $otherUser = User::factory()->create(['tenant_id' => $b->id, 'is_active' => true]);
        $otherUser->assignRole('admin');
        $this->actingAs($otherUser)->get(route('invoices.show', $invoiceId))->assertNotFound();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->get('/dashboard')->assertStatus(503);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '192.0.2.1'])
            ->get('/dashboard')->assertStatus(503);
        $this->app['env'] = 'production';
        $this->get('/dashboard')->assertStatus(503);
    }

    public function test_local_browser_seeder_refuses_testing_environment(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Il seeder richiede la modalità browser locale');
        (new \Database\Seeders\LocalBrowserTestSeeder())->run();
    }

    public function test_local_mail_redirects_all_recipients_to_the_test_address(): void
    {
        $recipient = 'local-test@example.test';
        config([
            'mail.default' => 'array',
            'mail.to' => ['address' => $recipient, 'name' => null],
            'local_browser_test.mail_recipient' => $recipient,
        ]);
        \Illuminate\Support\Facades\Mail::forgetMailers();
        Event::listen(\Illuminate\Mail\Events\MessageSending::class, [\App\Support\LocalBrowserTest::class, 'verifyMessage']);
        $message = null;
        Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($event) use (&$message): void {
            $message = $event->message;
        });

        \Illuminate\Support\Facades\Mail::raw('Test locale', function ($mail): void {
            $mail->to('customer@example.test')->cc('copy@example.test')->bcc('hidden@example.test')->subject('Test');
        });

        $this->assertNotNull($message);
        $this->assertSame([$recipient], array_map(fn ($address) => $address->getAddress(), $message->getTo()));
        $this->assertSame([], $message->getCc());
        $this->assertSame([], $message->getBcc());
    }

    public function test_local_mail_rejects_an_unredirected_recipient(): void
    {
        config(['mail.default' => 'array', 'local_browser_test.mail_recipient' => 'local-test@example.test']);
        $message = (new \Symfony\Component\Mime\Email())->to('customer@example.test');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Destinatari non validi');
        \App\Support\LocalBrowserTest::verifyMessage(new \Illuminate\Mail\Events\MessageSending($message, ['mailer' => 'array']));
    }

    public function test_local_mode_rejects_remote_smtp_and_fatturapa(): void
    {
        config([
            'mail.default' => 'local_test',
            'mail.mailers.local_test.host' => 'smtp.example.test',
            'mail.mailers.local_test.url' => null,
            'local_browser_test.mail_recipient' => 'local-test@example.test',
            'local_browser_test.enabled' => true,
        ]);
        $this->assertFalse(\App\Support\LocalBrowserTest::mailIsSafe());

        $this->app['env'] = 'local';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('FatturaPA non è disponibile');
        new \App\Services\FatturapaService();
    }

    public function test_public_logo_and_logout_remain_available(): void
    {
        Storage::persistentFake('public');
        $filename = 'test-logo-'.\Illuminate\Support\Str::uuid().'.png';
        $path = 'company-logos/'.$filename;
        Storage::disk('public')->put($path, 'test logo');

        try {
            $this->get('/company-logo/'.$filename)->assertOk();
            $this->actingAs(User::factory()->create())->post('/logout')->assertRedirect(route('login'));
        } finally {
            Storage::disk('public')->delete($path);
        }
    }

    #[DataProvider('jobs')]
    public function test_business_jobs_cannot_be_executed_directly(string $job): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(TenantTransitionLock::MESSAGE);
        (new $job(1))->handle();
    }

    public static function jobs(): array
    {
        return [
            [ArchiveOldReceivedInvoices::class],
            [DownloadPoolNotificationFiles::class],
            [DownloadReceivedInvoices::class],
            [PollFatturapaNotifications::class],
            [ProcessReceivedInvoices::class],
        ];
    }

    public function test_queue_worker_is_paused_without_popping_a_pending_job(): void
    {
        $id = DB::table('jobs')->insertGetId([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => time(),
            'created_at' => time(),
        ]);

        $this->assertFalse(Event::until(new Looping('database', 'default')));

        try {
            Artisan::call('queue:work', ['connection' => 'database', '--once' => true]);
            $this->fail('Il worker non deve partire durante la conversione.');
        } catch (RuntimeException $exception) {
            $this->assertSame(TenantTransitionLock::MESSAGE, $exception->getMessage());
        }

        $this->assertDatabaseHas('jobs', ['id' => $id, 'attempts' => 0, 'reserved_at' => null]);
    }

    public function test_scheduler_and_business_commands_fail_explicitly(): void
    {
        foreach (['schedule:run', 'assistance:expire-subscriptions'] as $command) {
            try {
                Artisan::call($command);
                $this->fail("Il comando {$command} deve essere bloccato.");
            } catch (RuntimeException $exception) {
                $this->assertSame(TenantTransitionLock::MESSAGE, $exception->getMessage());
            }
        }
    }
}
