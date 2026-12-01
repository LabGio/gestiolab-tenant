<?php

namespace App\Console\Commands;

use App\Services\AssistanceNotificationService;
use Illuminate\Console\Command;

class AssistanceNotifySubscriptions extends Command
{
    protected $signature = 'assistance:notify-subscriptions {--dry-run : Non invia email e non modifica il DB}';

    protected $description = 'Invia notifiche email per abbonamenti in scadenza / minuti bassi / esauriti e marca eventuali abbonamenti scaduti.';

    public function handle(AssistanceNotificationService $service): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        $dryRun = (bool) $this->option('dry-run');

        $counts = $service->notifySubscriptions(dryRun: $dryRun);

        $this->info('Done.');
        $this->line('Expired marked: ' . ($counts['expired'] ?? 0));
        $this->line('Expiring notified: ' . ($counts['expiring'] ?? 0));
        $this->line('Low remaining notified: ' . ($counts['low'] ?? 0));
        $this->line('Depleted notified: ' . ($counts['depleted'] ?? 0));

        return self::SUCCESS;
    }
}
