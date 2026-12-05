<?php

namespace App\Providers;

use App\Services\CompanyService;
use App\Services\AccountPasswordBrokerManager;
use App\Services\TenantContext;
use App\Support\DbAuditLogger;
use App\Support\LocalBrowserTest;
use App\Support\TenantTransitionLock;
use App\Support\TenantPresenceVerifier;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Foundation\Console\Kernel as LaravelConsoleKernel;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->singleton(CompanyService::class, function ($app) {
            return new CompanyService();
        });
        $this->app->extend('auth.password', fn ($manager, $app) => new AccountPasswordBrokerManager($app));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->app->make('validator')->setPresenceVerifier(new TenantPresenceVerifier($this->app['db']));
        DbAuditLogger::boot();

        if (app()->environment('local') && config('local_browser_test.enabled') === true) {
            $recipient = config('local_browser_test.mail_recipient');
            if ($recipient) {
                config(['mail.to' => ['address' => $recipient, 'name' => null]]);
            }
            Event::listen(MessageSending::class, [LocalBrowserTest::class, 'verifyMessage']);
        }

        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (in_array($event->command, ['queue:work', 'queue:listen', 'schedule:run', 'schedule:work'], true)) {
                TenantTransitionLock::deny();
            }
        });

        $this->app->booted(function (): void {
            $kernel = $this->app->make(ConsoleKernel::class);
            if ($kernel instanceof LaravelConsoleKernel) {
                $kernel->rerouteSymfonyCommandEvents();
            }
        });

        Queue::looping(function (): bool {
            static $reported = false;
            app(TenantContext::class)->clear();

            if (!$reported) {
                Log::warning(TenantTransitionLock::MESSAGE . ' Il worker non preleva job.');
                $reported = true;
            }

            return false;
        });

        $vatRates = collect([0, 4, 5, 10, 22]);

        try {
            if (Schema::hasTable('vat_rates')) {
                $dbVatRates = DB::table('vat_rates')
                    ->orderBy('rate')
                    ->pluck('rate')
                    ->map(fn ($rate) => (float) $rate)
                    ->values();

                if ($dbVatRates->isNotEmpty()) {
                    $vatRates = $dbVatRates;
                }
            }
        } catch (\Throwable $e) {
            // Use fallback values when DB is not available (e.g. during bootstrap/migrations).
        }

        View::share('vatRates', $vatRates);
    }
}
