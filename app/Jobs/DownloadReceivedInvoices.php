<?php

namespace App\Jobs;

use App\Jobs\Concerns\RequiresTenant;
use App\Services\PassiveInvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Exception;
use Throwable;

/**
 * Job per il download delle fatture ricevute da FatturaPA
 */
class DownloadReceivedInvoices implements ShouldQueue
{
    use Queueable;
    use RequiresTenant;

    public $timeout = 300;
    public $tries = 3;

    public function __construct(int $tenantId)
    {
        $this->setTenantId($tenantId);
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $this->assertTenantContext();
        $this->withTenantLock(fn () => $this->execute());
    }

    private function execute(): void
    {
        try {
            $correlationId = (string) Str::uuid();
            Log::withContext([
                'correlation_id' => $correlationId,
                'action' => 'passive-invoices.download-all.job',
            ]);

            Log::info('Inizio download fatture ricevute');

            $service = new PassiveInvoiceService();
            $report = $service->downloadAllReceivedInvoicesReport();
            if ($report['errors_count'] > 0 || $report['skipped_missing_key'] > 0
                || $report['skipped_unknown'] > 0) {
                throw new \RuntimeException('Download fatture passive incompleto.');
            }

            Log::info('Download completato', [
                'count' => $report['downloaded_count'],
            ]);

        } catch (Exception $e) {
            Log::error('Errore durante il download delle fatture ricevute', [
                'exception' => class_basename($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(?Throwable $exception): void
    {
        Log::error('Job DownloadReceivedInvoices fallito', [
            'tenant_id' => $this->tenantId,
            'exception' => $exception ? class_basename($exception) : null,
        ]);
    }
}
