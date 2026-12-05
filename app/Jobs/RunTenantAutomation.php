<?php

namespace App\Jobs;

use App\Jobs\Middleware\RequireTenantContext;
use App\Models\TenantFatturapaSettings;
use App\Services\TenantContext;
use App\Services\TenantFeatures;
use App\Services\TenantAutomationRecovery;
use App\Support\TenantTransitionLock;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class RunTenantAutomation implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 300;

    private const COMMANDS = [
        'assistance-expire' => ['assistance:expire-subscriptions', 'assistance'],
        'assistance-notify' => ['assistance:notify-subscriptions', 'assistance'],
        'agenda-reminders' => ['agenda:send-reminder-emails', 'agenda'],
        'fatturapa-poll' => ['fatturapa:poll', null],
        'passive-archive' => [null, null],
    ];

    public function __construct(
        public readonly int $tenantId,
        public readonly string $automation,
        private readonly ?string $scheduleToken = null,
    )
    {
        if ($tenantId < 1 || !isset(self::COMMANDS[$automation])) {
            throw new InvalidArgumentException('Lavoro aziendale non valido.');
        }
    }

    public function middleware(): array
    {
        return [new RequireTenantContext($this->tenantId, self::COMMANDS[$this->automation][1])];
    }

    public function handle(): void
    {
        app(TenantTransitionLock::class)->checkBusinessOperation();
        app(TenantContext::class)->assertTenant($this->tenantId);
        app(TenantAutomationRecovery::class)->withLock(
            $this->tenantId,
            $this->automation,
            fn () => $this->runAutomation(),
        );
    }

    private function runAutomation(): void
    {
        if ($this->scheduleToken !== null
            && !DB::table('tenant_automation_schedules')
                ->where('tenant_id', $this->tenantId)
                ->where('automation', $this->automation)
                ->where('pending_token', $this->scheduleToken)
                ->exists()) {
            Log::warning('Lavoro di automazione non più associato alla pianificazione; esecuzione ignorata.', [
                'tenant_id' => $this->tenantId,
                'automation' => $this->automation,
            ]);

            return;
        }
        [$command, $feature] = self::COMMANDS[$this->automation];
        if ($feature !== null && !app(TenantFeatures::class)->enabled($feature)) {
            throw new RuntimeException('Modulo aziendale non abilitato.');
        }
        if ($this->automation === 'fatturapa-poll' && !TenantFatturapaSettings::current()->polling_enabled) {
            $this->releaseSchedule();
            return;
        }
        if ($this->automation === 'passive-archive') {
            $settings = TenantFatturapaSettings::current();
            if ($settings->passive_enabled && (int) $settings->passive_archive_days > 0) {
                (new ArchiveOldReceivedInvoices($this->tenantId, (int) $settings->passive_archive_days))->handle();
            }
            $this->releaseSchedule();
            return;
        }
        if (Artisan::call($command, ['--tenant' => (string) $this->tenantId]) !== 0) {
            throw new RuntimeException('Automazione aziendale non riuscita.');
        }
        $this->releaseSchedule();
    }

    public function failed(?Throwable $exception): void
    {
        app(TenantAutomationRecovery::class)->withLock($this->tenantId, $this->automation, function () use ($exception): void {
            Log::error('Automazione aziendale fallita', [
                'tenant_id' => $this->tenantId,
                'automation' => $this->automation,
                'exception' => $exception ? class_basename($exception) : null,
            ]);
        });
    }

    private function releaseSchedule(): void
    {
        if ($this->scheduleToken === null) {
            return;
        }

        DB::table('tenant_automation_schedules')
            ->where('tenant_id', $this->tenantId)
            ->where('automation', $this->automation)
            ->where('pending_token', $this->scheduleToken)
            ->update(['pending_token' => null, 'updated_at' => now()]);
    }
}
