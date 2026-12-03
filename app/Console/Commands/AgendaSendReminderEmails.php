<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Services\AgendaService;
use Illuminate\Console\Command;

class AgendaSendReminderEmails extends Command
{
    use RunsForTenant;

    protected $signature = 'agenda:send-reminder-emails {--tenant= : ID azienda} {--dry-run : Non invia email e non modifica il DB}';

    protected $description = 'Invia le email di reminder per gli impegni agenda dovuti.';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        return $this->runForTenant('agenda', fn (): int => $this->sendReminders());
    }

    private function sendReminders(): int
    {
        $counts = app(AgendaService::class)->sendDueReminderEmails((bool) $this->option('dry-run'));

        $this->info('Done.');
        $this->line('Due reminders: ' . ($counts['due'] ?? 0));
        $this->line('Sent: ' . ($counts['sent'] ?? 0));
        $this->line('Skipped: ' . ($counts['skipped'] ?? 0));
        $this->line('Failed: ' . ($counts['failed'] ?? 0));

        return $counts['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
