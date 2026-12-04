<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Jobs\DownloadPoolNotificationFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Bus;

class FatturapaPoolDownloadFiles extends Command
{
    use RunsForTenant;

    protected $signature = 'fatturapa:pool-download-files
        {--tenant= : ID azienda}
        {--limit=50 : Numero massimo di file da scaricare}
        {--pending-only=1 : Scarica solo notifiche in stato pending (1/0)}
        {--only-passive=1 : Scarica solo notifiche passive (1/0)}
        {--sync=1 : Esegui in sync invece di queue (1/0)}';

    protected $description = 'Scarica i file collegati alle notifiche del Pool usando la URI (fallback quando PAAL è in errore)';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        return $this->runForTenant(null, function (): int {
            $limit = (int) $this->option('limit');
            $pendingOnly = (bool) ((int) $this->option('pending-only'));
            $onlyPassive = (bool) ((int) $this->option('only-passive'));
            $sync = (bool) ((int) $this->option('sync'));

            $job = new DownloadPoolNotificationFiles(
                app(\App\Services\TenantContext::class)->current()->id,
                limit: max(1, $limit),
                pendingOnly: $pendingOnly,
                onlyPassive: $onlyPassive,
            );

            if ($sync) {
                Bus::dispatchSync($job);
                $this->info('Download completato (sync).');
                return 0;
            }

            dispatch($job);
            $this->info('Job accodato: DownloadPoolNotificationFiles');
            return 0;
        });
    }
}
