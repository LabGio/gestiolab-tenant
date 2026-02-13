<?php

namespace App\Jobs;

use App\Models\FatturapaNotification;
use App\Services\FatturapaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class DownloadPoolNotificationFiles implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly int $limit = 50,
        private readonly bool $pendingOnly = true,
        private readonly bool $onlyPassive = true,
    ) {
    }

    public function handle(): void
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
            $path = 'fatturapa/pool/' . $fileName;

            if (Storage::disk('local')->exists($path)) {
                $notification->update(['file_path' => $path]);
                $skipped++;
                continue;
            }

            $content = $service->downloadFile($uri);

            if (!is_string($content) || $content === '') {
                $failed++;
                Log::warning('Pool download failed for notification', [
                    'notification_id' => $notification->id,
                    'fatturapa_notification_id' => $notification->fatturapa_notification_id,
                    'uri' => $this->safeUriForLogs($uri),
                ]);
                continue;
            }

            Storage::disk('local')->put($path, $content);
            $notification->update(['file_path' => $path]);
            $downloaded++;
        }

        Log::info('Pool download completed', [
            'downloaded' => $downloaded,
            'skipped' => $skipped,
            'failed' => $failed,
            'limit' => $this->limit,
        ]);
    }

    private function safeUriForLogs(string $uri): string
    {
        $parts = parse_url($uri);
        if (!is_array($parts)) {
            return '***';
        }

        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '***';
        $path = $parts['path'] ?? '';

        return $scheme . '://' . $host . $path . '?***';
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
