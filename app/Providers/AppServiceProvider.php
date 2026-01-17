<?php

namespace App\Providers;

use App\Services\CompanyService;
use App\Support\DbAuditLogger;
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
    }
}

