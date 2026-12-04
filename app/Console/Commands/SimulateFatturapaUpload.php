<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Models\Invoice;
use App\Services\FatturaXmlGenerator;
use App\Services\FatturaXmlPreflightService;
use App\Services\TenantFatturapaStorage;
use App\Support\TenantTransitionLock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SimulateFatturapaUpload extends Command
{
    use RunsForTenant;

    protected $signature = 'fatturapa:simulate {invoice_id? : ID della fattura da simulare}
                            {--tenant= : ID azienda}
                            {--list : Mostra le fatture aziendali}
                            {--dry-run : Simula senza inviare}';

    protected $description = 'Simula la generazione XML senza inviare la fattura';

    public function handle(): int
    {
        app(TenantTransitionLock::class)->checkBusinessOperation();

        return $this->runForTenant('fatturapa_send', fn (): int => $this->simulate());
    }

    private function simulate(): int
    {
        if ($this->option('list')) {
            $invoices = Invoice::query()->latest('invoice_date')->limit(20)->get();
            $this->table(
                ['ID', 'Numero', 'Data', 'Stato FatturaPA'],
                $invoices->map(fn (Invoice $invoice): array => [
                    $invoice->id,
                    $invoice->invoice_number ?? 'Bozza',
                    $invoice->invoice_date?->format('d/m/Y') ?? '',
                    $invoice->fatturapa_status ?? 'Non inviata',
                ])->all(),
            );

            return self::SUCCESS;
        }

        $invoiceId = $this->argument('invoice_id');
        if (!is_string($invoiceId) || !ctype_digit($invoiceId) || (int) $invoiceId < 1) {
            $this->error('Specificare un ID fattura valido oppure usare --list.');

            return self::FAILURE;
        }

        $invoice = Invoice::query()->find($invoiceId);
        if (!$invoice) {
            $this->error('Fattura non trovata per l’azienda selezionata.');

            return self::FAILURE;
        }

        $invoice->assertDocumentIssued();
        $errors = app(FatturaXmlPreflightService::class)->validateInvoice($invoice);
        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $generator = new FatturaXmlGenerator($invoice);
        $content = $generator->generate();
        $path = TenantFatturapaStorage::path('test', $generator->getFileName());
        if (!Storage::disk('local')->put($path, $content)) {
            $this->error('Impossibile salvare il file XML di simulazione.');

            return self::FAILURE;
        }

        $this->info('Simulazione completata; nessun invio al provider.');
        $this->line('XML salvato sul disco privato: '.$path);

        return self::SUCCESS;
    }
}
