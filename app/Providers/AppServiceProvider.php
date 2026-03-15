<?php

namespace App\Providers;

use App\Services\CompanyService;
use App\Support\DbAuditLogger;
use Illuminate\Support\Facades\DB;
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
        $this->app->singleton(CompanyService::class, function ($app) {
            return new CompanyService();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        DbAuditLogger::boot();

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

