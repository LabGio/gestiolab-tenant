<?php

namespace App\Console\Commands;

use App\Support\TenantTransitionLock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PruneExpiredAuditLogs extends Command
{
    protected $signature = 'audit:prune-expired';

    protected $description = 'Elimina gli eventi audit che hanno raggiunto un anno di conservazione.';

    public function handle(): int
    {
        app(TenantTransitionLock::class)->checkBusinessOperation();
        $connection = DB::connection(config('audit.db_connection'));
        $cutoff = now()->subYearNoOverflow();
        $deleted = 0;

        do {
            $batch = $connection->table('audit_logs')
                ->where('created_at', '<=', $cutoff)
                ->limit(1000)
                ->delete();
            $deleted += $batch;
        } while ($batch === 1000);

        Log::info('Pulizia audit scaduti completata', ['deleted' => $deleted]);
        $this->info("Eventi audit scaduti eliminati: $deleted.");

        return self::SUCCESS;
    }
}
