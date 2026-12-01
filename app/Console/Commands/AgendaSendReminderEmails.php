<?php

namespace App\Console\Commands;

use App\Services\AgendaService;
use Illuminate\Console\Command;

class AgendaSendReminderEmails extends Command
{
    protected $signature = 'agenda:send-reminder-emails {--dry-run : Non invia email e non modifica il DB}';

    protected $description = 'Invia le email di reminder per gli impegni agenda dovuti.';

    public function handle(AgendaService $agendaService): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        $counts = $agendaService->sendDueReminderEmails((bool) $this->option('dry-run'));

        $this->info('Done.');
        $this->line('Due reminders: ' . ($counts['due'] ?? 0));
        $this->line('Sent: ' . ($counts['sent'] ?? 0));
        $this->line('Skipped: ' . ($counts['skipped'] ?? 0));
        $this->line('Failed: ' . ($counts['failed'] ?? 0));

        return self::SUCCESS;
    }
}
