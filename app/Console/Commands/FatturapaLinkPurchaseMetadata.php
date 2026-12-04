<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Models\FatturapaNotification;
use Illuminate\Console\Command;

class FatturapaLinkPurchaseMetadata extends Command
{
    use RunsForTenant;

    protected $signature = 'fatturapa:link-purchase-metadata {--tenant= : ID azienda} {--dry-run : Do not write changes} {--limit=0 : Max MetaDati rows to process (0 = no limit)}';

    protected $description = 'Collega le notifiche Acquisto/MetaDati alla corrispondente Acquisto/Ricezione (come dettaglio).';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        return $this->runForTenant(null, fn (): int => $this->linkMetadata());
    }

    private function linkMetadata(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limit = (int) $this->option('limit');
        $limit = max(0, $limit);

        $query = FatturapaNotification::query()
            ->whereNull('parent_notification_id')
            ->where('notification_data->Direzione', 'Acquisto')
            ->where(function ($q) {
                $q->where('notification_data->Tipo', 'MetaDati')
                    ->orWhere('notification_data->Tipo', 'Metadati')
                    ->orWhere('notification_type', 'Metadati')
                    ->orWhere('fatturapa_notification_id', 'like', '%_MT_%');
            })
            ->orderBy('id');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $total = (int) $query->count();
        if ($total === 0) {
            $this->info('Nessuna notifica Acquisto/MetaDati da collegare.');
            return self::SUCCESS;
        }

        $this->info('MetaDati da processare: ' . $total . ($dryRun ? ' (dry-run)' : ''));

        $linked = 0;
        $skipped = 0;

        $query->chunkById(200, function ($rows) use (&$linked, &$skipped, $dryRun) {
            foreach ($rows as $meta) {
                [$sdi, $nomeFile] = $this->keysFromNotification($meta);

                if (!$sdi && !$nomeFile) {
                    $skipped++;
                    continue;
                }

                $receipt = $this->findReceipt($sdi, $nomeFile);
                if (!$receipt) {
                    $skipped++;
                    continue;
                }

                $linked++;

                if ($dryRun) {
                    continue;
                }

                $meta->update(['parent_notification_id' => $receipt->id]);

                if (($meta->status ?? null) === 'pending') {
                    $meta->markAsProcessed();
                }
            }
        });

        $this->info('Collegate: ' . $linked);
        $this->info('Saltate (orfane o senza chiavi): ' . $skipped);

        return self::SUCCESS;
    }

    /**
     * @return array{0:?string,1:?string} [IdentificativoSdI, NomeFile]
     */
    private function keysFromNotification(FatturapaNotification $notification): array
    {
        $data = is_array($notification->notification_data) ? $notification->notification_data : [];

        $sdi = $data['IdentificativoSdI']
            ?? $data['IdentificativoSDI']
            ?? $data['identificativo_sdi']
            ?? null;

        $nomeFile = $data['NomeFile']
            ?? $data['nome_file']
            ?? $notification->file_name
            ?? null;

        $sdi = is_string($sdi) ? trim($sdi) : null;
        $nomeFile = is_string($nomeFile) ? trim($nomeFile) : null;

        if ($sdi === '') {
            $sdi = null;
        }
        if ($nomeFile === '') {
            $nomeFile = null;
        }

        return [$sdi, $nomeFile];
    }

    private function findReceipt(?string $sdi, ?string $nomeFile): ?FatturapaNotification
    {
        $q = FatturapaNotification::query()
            ->whereNull('parent_notification_id')
            ->where('notification_data->Direzione', 'Acquisto')
            ->where('notification_data->Tipo', 'Ricezione');

        if ($sdi) {
            $q->where(function ($w) use ($sdi) {
                $w->where('notification_data->IdentificativoSdI', $sdi)
                    ->orWhere('notification_data->IdentificativoSDI', $sdi);
            });
        } elseif ($nomeFile) {
            $q->where(function ($w) use ($nomeFile) {
                $w->where('notification_data->NomeFile', $nomeFile)
                    ->orWhere('file_name', $nomeFile);
            });
        }

        return $q->latest('received_at')->first();
    }
}
