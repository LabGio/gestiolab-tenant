<?php

namespace App\Jobs;

use App\Jobs\Concerns\RequiresTenant;
use App\Services\PassiveInvoiceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Exception;
use Throwable;

/**
 * Job per il processing delle fatture ricevute
 */
class ProcessReceivedInvoices implements ShouldQueue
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
            Log::info('Inizio processing fatture ricevute');

            $service = new PassiveInvoiceService();
            $processed = $service->processPendingReceivedInvoices();

            Log::info('Processing completato', [
                'count' => $processed,
            ]);

        } catch (Exception $e) {
            Log::error('Errore durante il processing delle fatture ricevute', [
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
        Log::error('Job ProcessReceivedInvoices fallito', [
            'tenant_id' => $this->tenantId,
            'exception' => $exception ? class_basename($exception) : null,
        ]);
    }
}
