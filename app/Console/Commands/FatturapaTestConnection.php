<?php

namespace App\Console\Commands;

use App\Models\CompanySetting;
use App\Services\FatturapaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;

class FatturapaTestConnection extends Command
{
    protected $signature = 'fatturapa:test';
    protected $description = 'Testa la connessione al servizio FatturaPA e verifica la configurazione';

    public function handle()
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->info('  Test Configurazione FatturaPA');
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');
        $this->newLine();

        // Test 1: Verifica API Key
        $this->info('[1/4] Verifica API Key...');
        $apiKey = config('services.fatturapa.api_key', config('fatturapa.api_key'));

        if (empty($apiKey)) {
            $this->error('✗ API Key non configurata');
            $this->warn('Aggiungi FATTURAPA_API_KEY nel file .env');
            $this->newLine();
        } else {
            $this->info('✓ API Key configurata');
            $this->line('  Key: ' . substr($apiKey, 0, 10) . '...' . substr($apiKey, -5));
        }
        $this->newLine();

        // Test 2: Verifica connessione
        $this->info('[2/4] Test connessione al servizio...');

        if (!empty($apiKey)) {
            try {
                $service = new FatturapaService($apiKey);

                if ($service->verify()) {
                    $this->info('✓ Connessione al servizio FatturaPA: OK');

                    // Prova a ottenere le anagrafiche
                    $anagrafiche = $service->getAnagrafiche();
                    if ($anagrafiche) {
                        $this->info('✓ Anagrafiche recuperate con successo (' . count($anagrafiche) . ')');
                        $this->newLine();
                        $this->line('Dettagli anagrafiche (campi sicuri):');

                        $safeRows = collect($anagrafiche)
                            ->filter(fn ($row) => is_array($row))
                            ->take(10)
                            ->map(fn (array $row) => [
                                $row['Denominazione'] ?? '',
                                $row['IdCodice'] ?? '',
                                $row['CodiceFiscale'] ?? '',
                                $row['Guid'] ?? '',
                            ])
                            ->values()
                            ->toArray();

                        $this->table(
                            ['Denominazione', 'IdCodice', 'CodiceFiscale', 'Guid'],
                            $safeRows
                        );
                    }
                } else {
                    $this->error('✗ Impossibile connettersi a FatturaPA');
                    $this->warn('L\'API Key potrebbe non essere valida o il servizio potrebbe essere offline');
                }
            } catch (\Exception $e) {
                $this->error('✗ Errore: ' . $e->getMessage());
            }
        } else {
            $this->warn('⊘ Test saltato (API Key mancante)');
        }
        $this->newLine();

        // Test 3: Verifica configurazione aziendale
        $this->info('[3/4] Verifica configurazione aziendale...');

        try {
            $company = CompanySetting::first();

            if (!$company) {
                $this->error('✗ Configurazione aziendale non trovata');
                $this->warn('Esegui: php artisan db:seed --class=CompanySettingSeeder');
            } else {
                $this->info('✓ Configurazione aziendale presente');
                $this->newLine();
                $this->table(
                    ['Campo', 'Valore', 'Stato'],
                    [
                        ['Ragione Sociale', $company->company_name ?? '', $company->company_name ? '✓' : '✗ Mancante'],
                        ['P.IVA', $company->company_vat ?? '', $company->company_vat ? '✓' : '✗ Mancante'],
                        ['Codice Fiscale', $company->company_fiscal_code ?? '', $company->company_fiscal_code ? '✓' : '⚠ Opzionale'],
                        ['Indirizzo', $company->company_address ?? '', $company->company_address ? '✓' : '✗ Mancante'],
                        ['CAP', $company->company_zip ?? '', $company->company_zip ? '✓' : '✗ Mancante'],
                        ['Città', $company->company_city ?? '', $company->company_city ? '✓' : '✗ Mancante'],
                        ['Provincia', $company->company_province ?? '', $company->company_province ? '✓' : '✗ Mancante'],
                        ['Paese', $company->company_country_code ?? '', $company->company_country_code ? '✓' : '✗ Mancante'],
                        ['Email', $company->company_email ?? '', $company->company_email ? '✓' : '⚠ Opzionale'],
                        ['Telefono', $company->company_phone ?? '', $company->company_phone ? '✓' : '⚠ Opzionale'],
                    ]
                );

                // Controlla campi obbligatori
                $requiredFields = [
                    'company_name',
                    'company_vat',
                    'company_address',
                    'company_zip',
                    'company_city',
                    'company_province',
                    'company_country_code'
                ];

                $missingFields = [];
                foreach ($requiredFields as $field) {
                    if (empty($company->$field)) {
                        $missingFields[] = $field;
                    }
                }

                if (!empty($missingFields)) {
                    $this->newLine();
                    $this->warn('⚠ Campi obbligatori mancanti:');
                    foreach ($missingFields as $field) {
                        $this->line('  - ' . str_replace('company_', '', $field));
                    }
                    $this->newLine();
                    $this->warn('Completa questi dati prima di inviare fatture');
                }
            }
        } catch (\Exception $e) {
            $this->error('✗ Errore: ' . $e->getMessage());
        }
        $this->newLine();

        // Test 4: Verifica struttura cartelle
        $this->info('[4/4] Verifica struttura storage...');

        $directories = [
            'fatturapa/test',
            'fatturapa/invoices',
            'fatturapa/receipts',
            'fatturapa/received',
        ];

        foreach ($directories as $dir) {
            $path = storage_path('app/private/' . $dir);
            if (file_exists($path)) {
                $this->info('✓ ' . $dir);
            } else {
                $this->warn('⊘ ' . $dir . ' (verrà creata automaticamente)');
            }
        }

        $this->newLine();
        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');

        // Riepilogo finale
        $canSend = !empty($apiKey) && CompanySetting::first() && CompanySetting::first()->company_name;

        if ($canSend) {
            $this->info('✓ Sistema pronto per l\'invio delle fatture!');
            $this->newLine();
            $this->line('Prossimi passi:');
            $this->line('1. Testa l\'invio: php artisan fatturapa:simulate --list');
            $this->line('2. Simula invio: php artisan fatturapa:simulate {id} --dry-run');
            $this->line('3. Invia realmente: php artisan fatturapa:simulate {id}');
        } else {
            $this->error('✗ Sistema non pronto');
            $this->newLine();
            $this->line('Completa la configurazione:');
            if (empty($apiKey)) {
                $this->line('1. Aggiungi FATTURAPA_API_KEY nel file .env');
            }
            if (!CompanySetting::first() || !CompanySetting::first()->company_name) {
                $this->line('2. Completa i dati aziendali nel database');
            }
        }

        $this->info('━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━━');

        return 0;
    }
}
