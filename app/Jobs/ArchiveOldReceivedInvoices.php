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
 * Job per l'archiviazione delle fatture ricevute vecchie
 */
class ArchiveOldReceivedInvoices implements ShouldQueue
{
    use Queueable;
    use RequiresTenant;

    public $timeout = 300;
    public $tries = 2;

    public function __construct(int $tenantId, private int $daysOld = 90)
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
            Log::info('Inizio archiviazione fatture ricevute', [
                'days_old' => $this->daysOld,
            ]);

            $service = new PassiveInvoiceService();
            $archived = $service->archiveOldReceivedInvoices($this->daysOld);

            Log::info('Archiviazione completata', [
                'count' => $archived,
            ]);

        } catch (Exception $e) {
            Log::error('Errore durante l\'archiviazione delle fatture ricevute', [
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
        Log::error('Job ArchiveOldReceivedInvoices fallito', [
            'tenant_id' => $this->tenantId,
            'exception' => $exception ? class_basename($exception) : null,
        ]);
    }
}
