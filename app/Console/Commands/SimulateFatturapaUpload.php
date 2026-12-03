<?php

namespace App\Console\Commands;

use App\Models\Invoice;
use App\Models\CompanySetting;
use App\Services\FatturapaService;
use App\Services\FatturaXmlGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SimulateFatturapaUpload extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'fatturapa:simulate {invoice_id? : ID della fattura da inviare}
                            {--list : Mostra lista fatture disponibili}
                            {--dry-run : Simula senza inviare realmente}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Simula l\'invio di una fattura al sistema FatturaPA';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        // Se richiesto, mostra la lista delle fatture
        if ($this->option('list')) {
            $this->listInvoices();
            return 0;
        }

        // Ottieni l'ID della fattura
        $invoiceId = $this->argument('invoice_id');

        if (!$invoiceId) {
            // Mostra lista e chiedi all'utente di scegliere
            $this->listInvoices();
            $invoiceId = $this->ask('Inserisci l\'ID della fattura da inviare');

            if (!$invoiceId) {
                $this->error('ID fattura non valido');
                return 1;
            }
        }

        // Carica la fattura
        $invoice = Invoice::with(['customer', 'items'])->find($invoiceId);

        if (!$invoice) {
            $this->error("Fattura con ID {$invoiceId} non trovata");
            return 1;
        }

        // Verifica che la fattura non sia già stata inviata
        if ($invoice->isSentToFatturapa() && !$this->option('dry-run')) {
            $this->warn("La fattura {$invoice->invoice_number} è già stata inviata a FatturaPA");
            if (!$this->confirm('Vuoi procedere comunque?', false)) {
                return 0;
            }
        }

        $this->info("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        $this->info("  Simulazione invio fattura a FatturaPA");
        $this->info("━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━");
        $this->newLine();

        // Mostra info fattura
        $this->table(
            ['Campo', 'Valore'],
            [
                ['Numero Fattura', $invoice->invoice_number],
                ['Data', $invoice->invoice_date->format('d/m/Y')],
                ['Cliente', $invoice->customer->company_name ?? $invoice->customer->name],
                ['Totale', '€ ' . number_format($invoice->total, 2, ',', '.')],
                ['Stato FatturaPA', $invoice->fatturapa_status ?? 'Non inviata'],
            ]
        );

        $this->newLine();

        // Step 1: Verifica configurazione
        $this->info('[1/6] Verifica configurazione aziendale...');

        try {
            $companySetting = CompanySetting::first();
            if (!$companySetting) {
                $this->error('✗ Configurazione aziendale non trovata');
                $this->warn('Esegui: php artisan db:seed --class=CompanySettingSeeder');
                return 1;
            }
            $this->info("✓ Ragione Sociale: {$companySetting->company_name}");
            $this->info("✓ P.IVA: {$companySetting->company_vat}");
        } catch (\Exception $e) {
            $this->error('✗ Errore: ' . $e->getMessage());
            return 1;
        }

        // Step 2: Genera XML
        $this->info('[2/6] Generazione file XML...');

        try {
            $generator = new FatturaXmlGenerator($invoice);
            $xmlContent = $generator->generate();
            $fileName = $generator->getFileName();

            $this->info("✓ File generato: {$fileName}");
            $this->info("✓ Dimensione: " . strlen($xmlContent) . " bytes");

            // Mostra preview XML
            if ($this->option('verbose')) {
                $this->newLine();
                $this->line('Preview XML:');
                $this->line(substr($xmlContent, 0, 500) . '...');
                $this->newLine();
            }
        } catch (\Exception $e) {
            $this->error('✗ Errore generazione XML: ' . $e->getMessage());
            return 1;
        }

        // Se è un dry-run, salva solo localmente e termina
        if ($this->option('dry-run')) {
            $this->warn('[DRY-RUN] Modalità simulazione - non verrà inviato realmente');

            // Salva XML localmente
            $xmlPath = \App\Services\TenantFatturapaStorage::path('test', $fileName);
            Storage::disk('local')->put($xmlPath, $xmlContent);

            $this->info("✓ File salvato in: storage/app/{$xmlPath}");
            $this->newLine();
            $this->info('Simulazione completata con successo!');
            return 0;
        }

        // Step 3: Verifica API Key
        $this->info('[3/6] Verifica connessione FatturaPA...');

        try {
            $fatturapaService = new FatturapaService();

            if (!$fatturapaService->verify()) {
                $this->error('✗ Impossibile connettersi a FatturaPA');
                $this->warn('Verifica che la piattaforma abbia configurato la chiave aziendale.');
                return 1;
            }

            $this->info('✓ Connessione verificata');
        } catch (\Exception $e) {
            $this->error('✗ Errore: ' . $e->getMessage());
            return 1;
        }

        // Step 4: Avvia upload
        $this->info('[4/6] Avvio upload...');

        try {
            $uploadStartData = $fatturapaService->uploadStart($fileName);

            if (!$uploadStartData || !isset($uploadStartData['Complete'])) {
                throw new \Exception('Risposta incompleta da FatturaPA');
            }

            $uploadUrl = $uploadStartData['Complete'];
            $uploadName = $uploadStartData['Name'] ?? $fileName;

            $this->info("✓ Upload inizializzato");
            $this->info("✓ Upload URL ricevuto");
            $this->info("✓ Upload Name: {$uploadName}");
        } catch (\Exception $e) {
            $this->error('✗ Errore: ' . $e->getMessage());
            return 1;
        }

        // Step 5: Carica file
        $this->info('[5/6] Caricamento file XML...');

        try {
            if (!$fatturapaService->uploadFile($uploadUrl, $xmlContent, $fileName)) {
                throw new \Exception('Errore durante il caricamento del file');
            }

            $this->info('✓ File caricato con successo');

            // Salva XML localmente
            $xmlPath = \App\Services\TenantFatturapaStorage::path('invoices', $fileName);
            Storage::disk('local')->put($xmlPath, $xmlContent);
            $this->info("✓ Copia locale salvata in: {$xmlPath}");
        } catch (\Exception $e) {
            $this->error('✗ Errore: ' . $e->getMessage());
            return 1;
        }

        // Step 6: Completa upload e invia allo SDI
        $this->info('[6/6] Invio allo SDI (Sistema di Interscambio)...');

        try {
            if (!$fatturapaService->uploadStop($uploadName)) {
                throw new \Exception('Errore nel completamento dell\'upload');
            }

            $this->info('✓ Fattura inviata allo SDI');
        } catch (\Exception $e) {
            $this->error('✗ Errore: ' . $e->getMessage());
            return 1;
        }

        // Aggiorna database
        $invoice->update([
            'fatturapa_key' => $uploadName,
            'fatturapa_status' => 'sent',
            'fatturapa_sent_at' => now(),
            'fatturapa_xml_path' => $xmlPath,
            'fatturapa_error_message' => null,
            'fatturapa_error_details' => null,
        ]);

        Log::info('Fattura inviata a FatturaPA (simulazione)', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'fatturapa_key' => $uploadName,
        ]);

        $this->newLine();
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->info('  ✓ Invio completato con successo!');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->newLine();

        $this->info('Prossimi passi:');
        $this->line('1. Monitora lo stato con: php artisan fatturapa:poll');
        $this->line('2. Verifica le notifiche ricevute');
        $this->line('3. Controlla il dashboard FatturaPA nell\'applicazione web');

        return 0;
    }

    /**
     * Mostra la lista delle fatture disponibili
     */
    private function listInvoices()
    {
        $this->info('Fatture disponibili:');
        $this->newLine();

        $invoices = Invoice::with('customer')
            ->latest('invoice_date')
            ->limit(20)
            ->get();

        if ($invoices->isEmpty()) {
            $this->warn('Nessuna fattura trovata nel database');
            $this->info('Crea prima una fattura usando l\'applicazione web');
            return;
        }

        $tableData = $invoices->map(function ($invoice) {
            return [
                'ID' => $invoice->id,
                'Numero' => $invoice->invoice_number,
                'Data' => $invoice->invoice_date->format('d/m/Y'),
                'Cliente' => substr($invoice->customer->company_name ?? $invoice->customer->name, 0, 30),
                'Totale' => '€ ' . number_format($invoice->total, 2, ',', '.'),
                'Stato FatturaPA' => $invoice->fatturapa_status ?? 'Non inviata',
            ];
        })->toArray();

        $this->table(
            ['ID', 'Numero', 'Data', 'Cliente', 'Totale', 'Stato FatturaPA'],
            $tableData
        );
    }
}
