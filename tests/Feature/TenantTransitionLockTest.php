<?php

namespace Tests\Feature;

use App\Jobs\ArchiveOldReceivedInvoices;
use App\Jobs\DownloadPoolNotificationFiles;
use App\Jobs\DownloadReceivedInvoices;
use App\Jobs\PollFatturapaNotifications;
use App\Jobs\ProcessReceivedInvoices;
use App\Http\Controllers\CronController;
use App\Models\User;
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
