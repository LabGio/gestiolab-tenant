<?php

namespace App\Jobs;

use App\Services\PassiveInvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Exception;

/**
 * Job per l'archiviazione delle fatture ricevute vecchie
 */
class ArchiveOldReceivedInvoices implements ShouldQueue
{
    use Queueable;

    public $timeout = 300;
    public $tries = 2;

    private PassiveInvoiceService $service;

    /**
     * Create a new job instance.
     */
    public function __construct(private int $daysOld = 90)
    {
        $this->service = new PassiveInvoiceService();
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Log::info('Inizio archiviazione fatture ricevute', [
                'days_old' => $this->daysOld,
            ]);

            $archived = $this->service->archiveOldReceivedInvoices($this->daysOld);

            Log::info('Archiviazione completata', [
                'count' => $archived,
            ]);

        } catch (Exception $e) {
            Log::error('Errore durante l\'archiviazione delle fatture ricevute', [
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
        Log::error('Job ArchiveOldReceivedInvoices fallito', [
            'error' => $exception->getMessage(),
        ]);
    }
}
