<?php

namespace App\Jobs;

use App\Jobs\Concerns\RequiresTenant;
use App\Models\FatturapaNotification;
use App\Services\FatturapaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

class DownloadPoolNotificationFiles implements ShouldQueue
{
    use Queueable;
    use RequiresTenant;

    public int $timeout = 300;
    public int $tries = 3;

    public function __construct(
        int $tenantId,
        private readonly int $limit = 50,
        private readonly bool $pendingOnly = true,
        private readonly bool $onlyPassive = true,
    ) {
        $this->setTenantId($tenantId);
    }

    public function handle(): void
    {
        $this->assertTenantContext();
        $this->withTenantLock(fn () => $this->execute());
    }

    private function execute(): void
    {
        $query = FatturapaNotification::query();

        if ($this->pendingOnly) {
            $query->where('status', 'pending');
        }

        if ($this->onlyPassive) {
            // Prefer Pool JSON direction (Direzione=Acquisto). Keep RowKey fallback for legacy rows.
            $query->where(function ($q) {
                $q->where('notification_data->Direzione', 'Acquisto')
                    ->orWhere('fatturapa_notification_id', 'like', '%-A-%');
            });
        }

        // Only rows with a URI and not yet downloaded.
        $query
            ->whereNotNull('notification_data')
            ->whereNotNull('notification_data->URI')
            ->where(function ($q) {
                $q->whereNull('file_path')->orWhere('file_path', '');
            })
            ->orderBy('received_at', 'desc')
            ->limit(max(1, $this->limit));

        $notifications = $query->get();

        if ($notifications->isEmpty()) {
            Log::info('Pool download: no notification files to download', [
                'limit' => $this->limit,
                'pending_only' => $this->pendingOnly,
                'only_passive' => $this->onlyPassive,
            ]);
            return;
        }

        $service = new FatturapaService();

        $downloaded = 0;
        $skipped = 0;
        $failed = 0;
        $converted = 0;

        foreach ($notifications as $notification) {
            $data = $notification->notification_data;
            $uri = is_array($data) ? ($data['URI'] ?? null) : null;

            if (!is_string($uri) || trim($uri) === '') {
                $skipped++;
                continue;
            }

            $fileName = $notification->file_name
                ?: $this->fileNameFromUri($uri)
                ?: ('pool_' . $notification->id);

            $fileName = $this->sanitizeFileName($fileName);
            $path = \App\Services\TenantFatturapaStorage::documentPath('pool', $fileName, $notification);

            $isP7m = (bool) preg_match('/\.p7m$/iu', $fileName);
            $xmlFileName = null;
            $xmlPath = null;
            if ($isP7m) {
                $xmlFileName = preg_replace('/\.p7m$/iu', '', $fileName) ?: ('pool_' . $notification->id);
                if (!preg_match('/\.xml$/iu', $xmlFileName)) {
                    $xmlFileName .= '.xml';
                }
                $xmlFileName = $this->sanitizeFileName($xmlFileName);
                $xmlPath = \App\Services\TenantFatturapaStorage::documentPath('pool', $xmlFileName, $notification);
            }

            if (Storage::disk('local')->exists($path)) {
                // If we already have the .xml extracted from a previously downloaded .p7m, point to it.
                if ($isP7m && is_string($xmlPath) && is_string($xmlFileName) && Storage::disk('local')->exists($xmlPath)) {
                    $notification->update([
                        'file_path' => $xmlPath,
                        'file_name' => $xmlFileName,
                    ]);
                    $skipped++;
                    continue;
                }

                // Otherwise, try to extract XML now.
                if ($isP7m && is_string($xmlPath) && is_string($xmlFileName)) {
                    $ok = $this->tryConvertStoredP7mToXml($path, $xmlPath);
                    if ($ok) {
                        $notification->update([
                            'file_path' => $xmlPath,
                            'file_name' => $xmlFileName,
                        ]);
                        $converted++;
                        $skipped++;
                        continue;
                    }
                }

                $updates = ['file_path' => $path];
                if (empty($notification->file_name)) {
                    $updates['file_name'] = $fileName;
                }
                $notification->update($updates);
                $skipped++;
                continue;
            }

            $content = $service->downloadFile($uri);

            if (!is_string($content) || $content === '') {
                $failed++;
                Log::warning('Pool download failed for notification', [
                    'tenant_id' => $this->tenantId,
                    'notification_id' => $notification->id,
                ]);
                continue;
            }

            if (!Storage::disk('local')->put($path, $content)) {
                throw new \RuntimeException('Impossibile salvare il file della notifica.');
            }

            // If downloaded file is a .p7m, try to extract the inner XML and store it as .xml.
            if ($isP7m && is_string($xmlPath) && is_string($xmlFileName)) {
                if (Storage::disk('local')->exists($xmlPath)) {
                    $notification->update([
                        'file_path' => $xmlPath,
                        'file_name' => $xmlFileName,
                    ]);
                    $converted++;
                    $downloaded++;
                    continue;
                }

                $ok = $this->tryConvertStoredP7mToXml($path, $xmlPath);
                if ($ok) {
                    $notification->update([
                        'file_path' => $xmlPath,
                        'file_name' => $xmlFileName,
                    ]);
                    $converted++;
                    $downloaded++;
                    continue;
                }
            }

            $updates = ['file_path' => $path];
            if (empty($notification->file_name)) {
                $updates['file_name'] = $fileName;
            }
            $notification->update($updates);
            $downloaded++;
        }

        Log::info('Pool download completed', [
            'downloaded' => $downloaded,
            'skipped' => $skipped,
            'failed' => $failed,
            'converted' => $converted,
            'limit' => $this->limit,
        ]);
        if ($failed > 0) {
            throw new \RuntimeException('Download file Pool incompleto.');
        }
    }

    private function tryConvertStoredP7mToXml(string $p7mStoragePath, string $xmlStoragePath): bool
    {
        if (!Storage::disk('local')->exists($p7mStoragePath)) {
            return false;
        }

        $inputFull = Storage::disk('local')->path($p7mStoragePath);
        $tmpRel = \App\Services\TenantFatturapaStorage::path('tmp', 'pool_extract_' . uniqid('', true) . '.xml');
        Storage::disk('local')->makeDirectory(dirname($tmpRel));
        $outputFull = Storage::disk('local')->path($tmpRel);

        // Explicit command list (array-args) to avoid shell parsing.
        $runs = [
            ['openssl', 'cms', '-verify', '-inform', 'DER', '-in', $inputFull, '-noverify', '-out', $outputFull],
            ['openssl', 'smime', '-verify', '-inform', 'DER', '-in', $inputFull, '-noverify', '-out', $outputFull],
            ['openssl', 'cms', '-verify', '-inform', 'PEM', '-in', $inputFull, '-noverify', '-out', $outputFull],
            ['openssl', 'smime', '-verify', '-inform', 'PEM', '-in', $inputFull, '-noverify', '-out', $outputFull],
        ];

        $xmlContent = null;

        try {
            foreach ($runs as $args) {
                if ((file_exists($outputFull) || is_link($outputFull)) && !unlink($outputFull)) {
                    throw new \RuntimeException('Impossibile eliminare il file temporaneo XML.');
                }
                try {
                    $p = new Process($args);
                    $p->setTimeout(25);
                    $p->run();

                    if (!$p->isSuccessful()) {
                        continue;
                    }

                    if (!is_file($outputFull) || filesize($outputFull) <= 0) {
                        continue;
                    }

                    $out = file_get_contents($outputFull);
                    if (!is_string($out) || trim($out) === '') {
                        continue;
                    }

                    $trim = ltrim($out);
                    if (!str_starts_with($trim, '<') && !str_starts_with($trim, '<?xml')) {
                        continue;
                    }
                    if (!str_contains($out, 'FatturaElettronica')) {
                        continue;
                    }

                    $xmlContent = $out;
                    break;
                } catch (\Symfony\Component\Process\Exception\ProcessTimedOutException $e) {
                    Log::warning('Estrazione XML Pool scaduta', ['exception' => class_basename($e)]);
                    continue;
                }
            }
        } finally {
            \App\Services\TenantPrivateStorage::assertNoSymlinks('local', $tmpRel);
            if (Storage::disk('local')->exists($tmpRel) && !Storage::disk('local')->delete($tmpRel)) {
                throw new \RuntimeException('Impossibile eliminare il file temporaneo XML.');
            }
        }

        if (!is_string($xmlContent) || trim($xmlContent) === '') {
            return false;
        }

        if (!Storage::disk('local')->put($xmlStoragePath, $xmlContent)) {
            throw new \RuntimeException('Impossibile salvare il file XML della notifica.');
        }
        return true;
    }

    private function fileNameFromUri(string $uri): ?string
    {
        $parts = parse_url($uri);
        $path = is_array($parts) ? ($parts['path'] ?? null) : null;
        if (!is_string($path) || $path === '') {
            return null;
        }

        $base = basename($path);
        return $base !== '' ? $base : null;
    }

    private function sanitizeFileName(string $fileName): string
    {
        $fileName = trim($fileName);
        $fileName = str_replace(['\\', '/'], '_', $fileName);
        $fileName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $fileName) ?: 'file';

        return ltrim($fileName, '.');
    }
}
