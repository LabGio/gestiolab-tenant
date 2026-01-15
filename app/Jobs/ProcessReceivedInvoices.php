<?php

namespace App\Jobs;

use App\Services\PassiveInvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Exception;

/**
 * Job per il processing delle fatture ricevute
 */
class ProcessReceivedInvoices implements ShouldQueue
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
            Log::info('Inizio processing fatture ricevute');

            $processed = $this->service->processPendingReceivedInvoices();

            Log::info('Processing completato', [
                'count' => $processed,
            ]);

        } catch (Exception $e) {
            Log::error('Errore durante il processing delle fatture ricevute', [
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
        Log::error('Job ProcessReceivedInvoices fallito', [
            'error' => $exception->getMessage(),
        ]);
    }
}
