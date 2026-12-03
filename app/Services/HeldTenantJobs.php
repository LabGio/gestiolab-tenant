<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Queue\Jobs\DatabaseJob;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class HeldTenantJobs
{
    public function park(DatabaseJob $job, int $tenantId, ?string $feature): void
    {
        $table = $this->queueTable($job->getConnectionName());
        DB::transaction(function () use ($job, $tenantId, $feature, $table): void {
            $row = DB::table($table)->where('id', $job->getJobId())->lockForUpdate()->first();
            if (!$row || $row->reserved_at === null
                || (int) $row->attempts !== $job->attempts()
                || (int) $row->reserved_at !== (int) $job->getJobRecord()->reserved_at) {
                throw new RuntimeException('Il lavoro da sospendere non è più riservato.');
            }

            DB::table('tenant_held_jobs')->insert([
                'tenant_id' => $tenantId,
                'feature' => $feature,
                'connection' => $job->getConnectionName(),
                'queue' => $job->getQueue(),
                'payload' => $job->getRawBody(),
                'attempts' => max(0, $job->attempts() - 1),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $job->delete();
        });
    }

    public function releaseReady(): int
    {
        $released = 0;
        DB::table('tenant_held_jobs')->orderBy('id')->chunkById(100, function ($jobs) use (&$released): void {
            foreach ($jobs as $job) {
                $released += DB::transaction(function () use ($job): int {
                    $held = DB::table('tenant_held_jobs')->where('id', $job->id)->lockForUpdate()->first();
                    if (!$held) {
                        return 0;
                    }

                    $tenant = Tenant::query()->whereKey($held->tenant_id)->lockForUpdate()->first();
                    if ($tenant && ($tenant->status !== Tenant::STATUS_ACTIVE
                        || ($held->feature !== null && !app(TenantFeatures::class)->enabled($held->feature, $tenant)))) {
                        return 0;
                    }

                    DB::table($this->queueTable($held->connection))->insert([
                        'queue' => $held->queue,
                        'payload' => $held->payload,
                        'attempts' => $held->attempts,
                        'reserved_at' => null,
                        'available_at' => time(),
                        'created_at' => time(),
                    ]);
                    DB::table('tenant_held_jobs')->where('id', $held->id)->delete();

                    return 1;
                });
            }
        });

        return $released;
    }

    private function queueTable(string $connection): string
    {
        $config = config("queue.connections.$connection");
        if (!is_array($config) || ($config['driver'] ?? null) !== 'database'
            || ($config['connection'] ?? config('database.default')) !== DB::getDefaultConnection()
            || !is_string($config['table'] ?? null) || $config['table'] === '') {
            throw new RuntimeException('La coda dei lavori aziendali deve usare il database applicativo.');
        }

        return $config['table'];
    }
}
