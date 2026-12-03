<?php

namespace App\Console\Commands;

use App\Services\HeldTenantJobs;
use App\Services\TenantAutomationDispatcher;
use App\Support\TenantTransitionLock;
use Illuminate\Console\Command;

class DispatchTenantAutomations extends Command
{
    protected $signature = 'tenants:dispatch-automations';

    protected $description = 'Accoda le automazioni aziendali abilitate e ripristina i lavori in attesa.';

    public function handle(): int
    {
        app(TenantTransitionLock::class)->checkBusinessOperation();
        $dispatched = app(TenantAutomationDispatcher::class)->dispatchDue(now());
        $released = app(HeldTenantJobs::class)->releaseReady();
        $this->info("Lavori ripristinati: $released; accodati: $dispatched.");

        return self::SUCCESS;
    }
}
