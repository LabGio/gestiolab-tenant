<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Models\Tenant;
use App\Services\AgendaService;
use App\Services\TenantAutomationRecovery;
use App\Services\TenantContext;
use App\Services\TenantFeatures;
use Illuminate\Console\Command;
use Illuminate\Auth\Access\AuthorizationException;
use RuntimeException;

class AgendaSendReminderEmails extends Command
{
    use RunsForTenant;

    protected $signature = 'agenda:send-reminder-emails {--tenant= : ID azienda} {--dry-run : Non invia email e non modifica il DB}';

    protected $description = 'Invia le email di reminder per gli impegni agenda dovuti.';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        return $this->runForTenant('agenda', function (): int {
            $tenantId = (int) app(TenantContext::class)->current()->getKey();

            return app(TenantAutomationRecovery::class)->withLock($tenantId, 'agenda-reminders', function () use ($tenantId): int {
                $tenant = Tenant::query()->whereKey($tenantId)->where('status', Tenant::STATUS_ACTIVE)->first();
                if (!$tenant) {
                    throw new AuthorizationException('Azienda del comando inesistente o non attiva.');
                }
                if (!app(TenantFeatures::class)->enabled('agenda', $tenant)) {
                    throw new RuntimeException('Modulo aziendale non abilitato: agenda');
                }

                return $this->sendReminders();
            });
        });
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
