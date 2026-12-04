<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class TenantAutomationRecovery
{
    public function orphaned(): Collection
    {
        return DB::table('tenant_automation_schedules')
            ->join('tenants', 'tenants.id', '=', 'tenant_automation_schedules.tenant_id')
            ->whereNotNull('pending_token')
            ->select('tenant_automation_schedules.*', 'tenants.name as tenant_name')
            ->orderBy('tenant_automation_schedules.id')
            ->get()
            ->filter(fn (object $schedule): bool => DB::transaction(
                fn (): bool => !$this->hasQueuedOrHeldJob($schedule),
            ))
            ->values();
    }

    public function resolve(int $scheduleId, string $expectedToken, string $resolution): void
    {
        if (!in_array($resolution, ['completed', 'retry'], true)) {
            throw new \InvalidArgumentException('Risoluzione non valida.');
        }

        $schedule = DB::table('tenant_automation_schedules')->where('id', $scheduleId)->first();
        if (!$schedule || $schedule->pending_token !== $expectedToken) {
            throw new TenantAutomationRecoveryException('La pianificazione non richiede più una verifica.');
        }

        $this->withLock((int) $schedule->tenant_id, $schedule->automation, function () use ($schedule, $resolution): void {
            DB::transaction(function () use ($schedule, $resolution): void {
                DB::table('tenants')->where('id', $schedule->tenant_id)->lockForUpdate()->first()
                    ?? throw new TenantAutomationRecoveryException('Azienda non più disponibile.');
                $current = DB::table('tenant_automation_schedules')->where('id', $schedule->id)
                    ->lockForUpdate()->first();
                if (!$current || $current->pending_token !== $schedule->pending_token) {
                    throw new TenantAutomationRecoveryException('La pianificazione è cambiata; aggiornare la pagina.');
                }
                if ($this->hasQueuedOrHeldJob($current)) {
                    throw new TenantAutomationRecoveryException('Il lavoro è ancora presente in coda o in attesa.');
                }

                DB::table('tenant_automation_schedules')->where('id', $current->id)->update([
                    'pending_token' => null,
                    'last_slot' => $resolution === 'retry' ? null : $current->last_slot,
                    'updated_at' => now(),
                ]);
                Log::info('Pianificazione verificata dalla piattaforma', [
                    'tenant_id' => $current->tenant_id,
                    'automation' => $current->automation,
                    'resolution' => $resolution,
                    'platform_account_id' => auth('platform')->id(),
                ]);
            });
        });
    }

    public function withLock(int $tenantId, string $automation, Closure $callback): mixed
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('Il recupero delle automazioni richiede MySQL.');
        }

        $name = 'auto:'.substr(hash('sha256', $connection->getDatabaseName().'|'.$tenantId.'|'.$automation), 0, 59);
        $result = $connection->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$name]);
        if ($result === null || $result->acquired === null) {
            throw new RuntimeException('Impossibile acquisire il blocco della pianificazione.');
        }
        if ((int) $result->acquired !== 1) {
            throw new TenantAutomationRecoveryException('Un lavoro per questa pianificazione è ancora in esecuzione.');
        }

        try {
            return $callback();
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
        }
    }

    private function hasQueuedOrHeldJob(object $schedule): bool
    {
        if (!is_string($schedule->pending_token) || !Str::isUuid($schedule->pending_token)) {
            throw new RuntimeException('Token di pianificazione non valido.');
        }

        $queue = config('queue.connections.database');
        if (!is_array($queue) || ($queue['driver'] ?? null) !== 'database'
            || ($queue['connection'] ?? config('database.default')) !== DB::getDefaultConnection()
            || !is_string($queue['table'] ?? null) || $queue['table'] === '') {
            throw new RuntimeException('La coda delle automazioni deve usare il database applicativo.');
        }

        $token = '%'.$schedule->pending_token.'%';
        $queued = DB::table($queue['table'])->selectRaw('1')->where('payload', 'like', $token);
        $held = DB::table('tenant_held_jobs')->selectRaw('1')
            ->where('tenant_id', $schedule->tenant_id)
            ->where('payload', 'like', $token);

        return DB::query()->fromSub($queued->unionAll($held), 'automation_jobs')->exists();
    }
}
