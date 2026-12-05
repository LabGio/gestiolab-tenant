<?php

namespace App\Services;

use App\Jobs\RunTenantAutomation;
use App\Models\Tenant;
use App\Models\TenantFatturapaSettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;

class TenantAutomationDispatcher
{
    public function dispatchDue(CarbonInterface $now): int
    {
        $this->assertQueueConfiguration();
        $count = 0;
        Tenant::query()->where('status', Tenant::STATUS_ACTIVE)->orderBy('id')
            ->chunkById(100, function ($tenants) use ($now, &$count): void {
                foreach ($tenants as $candidate) {
                    $count += $this->dispatchForTenant($candidate, $now);
                }
            });

        return $count;
    }

    private function assertQueueConfiguration(): void
    {
        $queueConfig = config('queue.connections.database');
        if (config('queue.default') !== 'database'
            || !is_array($queueConfig) || ($queueConfig['driver'] ?? null) !== 'database'
            || ($queueConfig['connection'] ?? config('database.default')) !== DB::getDefaultConnection()
            || ($queueConfig['after_commit'] ?? false)
            || (int) ($queueConfig['retry_after'] ?? 0) <= 300) {
            throw new RuntimeException('La coda database deve usare il database applicativo, after_commit disattivo e retry_after superiore a 300 secondi.');
        }
    }

    public function dispatchForTenant(Tenant $candidate, CarbonInterface $now): int
    {
        $this->assertQueueConfiguration();
        $local = $now->copy()->setTimezone(config('app.timezone'));
        $work = [
            ['assistance-expire', 'assistance', $local->format('H:i') >= '07:50' ? $local->toDateString() : null],
            ['assistance-notify', 'assistance', $local->format('H:i') >= '08:00' ? $local->toDateString() : null],
            ['agenda-reminders', 'agenda', (string) intdiv($now->getTimestamp(), 300)],
        ];
        $settings = TenantFatturapaSettings::query()->find($candidate->id)
            ?? throw new RuntimeException('Impostazioni FatturaPA aziendali non configurate.');
        if ($settings->passive_enabled && (int) $settings->passive_archive_days > 0) {
            $work[] = ['passive-archive', null, $local->toDateString()];
        }
        if ($settings->polling_enabled) {
            $interval = (int) $settings->polling_interval;
            if ($interval < 60 || $interval % 60 !== 0) {
                throw new RuntimeException('Intervallo polling FatturaPA aziendale non valido.');
            }
            if ($settings->getRawOriginal('api_key')) {
                $work[] = ['fatturapa-poll', null, $interval.':'.intdiv($now->getTimestamp(), $interval)];
            } else {
                Log::warning('Polling FatturaPA non pianificato: chiave aziendale non configurata.', [
                    'tenant_id' => $candidate->id,
                ]);
            }
        }
        $count = 0;
        foreach ($work as [$automation, $feature, $slot]) {
            if ($slot === null) {
                continue;
            }
            $count += DB::transaction(function () use ($candidate, $automation, $feature, $slot): int {
                $tenant = Tenant::query()->whereKey($candidate->id)->lockForUpdate()->first();
                if (!$tenant || $tenant->status !== Tenant::STATUS_ACTIVE
                    || ($feature !== null && !app(TenantFeatures::class)->enabled($feature, $tenant))) {
                    return 0;
                }
                if (in_array($automation, ['fatturapa-poll', 'passive-archive'], true)) {
                    $settings = TenantFatturapaSettings::query()->whereKey($tenant->id)->lockForUpdate()->first();
                    if (!$settings) {
                        throw new RuntimeException('Impostazioni FatturaPA aziendali non configurate.');
                    }
                    if ($automation === 'passive-archive') {
                        if (!$settings->passive_enabled || (int) $settings->passive_archive_days <= 0) {
                            return 0;
                        }
                    } elseif (!$settings->polling_enabled || !$settings->getRawOriginal('api_key')) {
                        return 0;
                    } else {
                        $interval = (int) $settings->polling_interval;
                        if ($interval < 60 || $interval % 60 !== 0) {
                            throw new RuntimeException('Intervallo polling FatturaPA aziendale non valido.');
                        }
                        if (!str_starts_with($slot, $interval.':')) {
                            return 0;
                        }
                    }
                }
                $schedule = DB::table('tenant_automation_schedules')
                    ->where('tenant_id', $tenant->id)->where('automation', $automation)
                    ->lockForUpdate()->first();
                if ($schedule && ($schedule->pending_token !== null || $schedule->last_slot === $slot)) {
                    return 0;
                }
                $token = (string) Str::uuid();
                if ($schedule) {
                    DB::table('tenant_automation_schedules')->where('id', $schedule->id)->update([
                        'last_slot' => $slot, 'pending_token' => $token, 'updated_at' => now(),
                    ]);
                } else {
                    DB::table('tenant_automation_schedules')->insert([
                        'tenant_id' => $tenant->id, 'automation' => $automation,
                        'last_slot' => $slot, 'pending_token' => $token,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                Queue::connection('database')->push(new RunTenantAutomation($tenant->id, $automation, $token));

                return 1;
            });
        }

        return $count;
    }
}
