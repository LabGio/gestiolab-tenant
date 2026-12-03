<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Services\AssistanceNotificationService;
use Illuminate\Console\Command;

class AssistanceNotifySubscriptions extends Command
{
    use RunsForTenant;

    protected $signature = 'assistance:notify-subscriptions {--tenant= : ID azienda} {--dry-run : Non invia email e non modifica il DB}';

    protected $description = 'Invia notifiche email per abbonamenti in scadenza / minuti bassi / esauriti e marca eventuali abbonamenti scaduti.';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        return $this->runForTenant('assistance', fn (): int => $this->notifySubscriptions());
    }

    private function notifySubscriptions(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $counts = app(AssistanceNotificationService::class)->notifySubscriptions(dryRun: $dryRun);

        $this->info('Done.');
        $this->line('Expired marked: ' . ($counts['expired'] ?? 0));
        $this->line('Expiring notified: ' . ($counts['expiring'] ?? 0));
        $this->line('Low remaining notified: ' . ($counts['low'] ?? 0));
        $this->line('Depleted notified: ' . ($counts['depleted'] ?? 0));
        $this->line('Failed: ' . $counts['failed']);

        return $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
