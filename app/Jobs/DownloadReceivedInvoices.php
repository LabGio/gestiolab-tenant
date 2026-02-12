<?php

namespace App\Jobs;

use App\Services\PassiveInvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Exception;

/**
 * Job per il download delle fatture ricevute da FatturaPA
 */
class DownloadReceivedInvoices implements ShouldQueue
{
    use Queueable;

    public $timeout = 300;
    public $tries = 3;

    private PassiveInvoiceService $service;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        $this->service = new PassiveInvoiceService();
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $correlationId = (string) Str::uuid();
            Log::withContext([
                'correlation_id' => $correlationId,
                'action' => 'passive-invoices.download-all.job',
            ]);

            Log::info('Inizio download fatture ricevute');

            $downloaded = $this->service->downloadAllReceivedInvoices();

            Log::info('Download completato', [
                'count' => count($downloaded),
            ]);

        } catch (Exception $e) {
            Log::error('Errore durante il download delle fatture ricevute', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(Exception $exception): void
    {
        Log::error('Job DownloadReceivedInvoices fallito', [
            'error' => $exception->getMessage(),
        ]);
    }
}
