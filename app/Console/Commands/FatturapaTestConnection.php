<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Models\TenantFatturapaSettings;
use App\Services\CompanyService;
use App\Services\FatturapaService;
use App\Support\TenantTransitionLock;
use Illuminate\Console\Command;

class FatturapaTestConnection extends Command
{
    use RunsForTenant;

    protected $signature = 'fatturapa:test {--tenant= : ID azienda}';

    protected $description = 'Verifica la configurazione e la connessione FatturaPA aziendali';

    public function handle(): int
    {
        app(TenantTransitionLock::class)->checkBusinessOperation();

        return $this->runForTenant(null, fn (): int => $this->checkConnection());
    }

    private function checkConnection(): int
    {
        if (!TenantFatturapaSettings::current()->getRawOriginal('api_key')) {
            $this->error('Chiave FatturaPA aziendale non configurata.');

            return self::FAILURE;
        }

        $company = app(CompanyService::class)->getActiveCompany();
        if (!$company) {
            $this->error('Configurazione aziendale attiva non trovata.');

            return self::FAILURE;
        }

        $address = $company->legalAddress();
        $missing = [];
        foreach ([
            'ragione sociale' => $company->company_name,
            'partita IVA' => $company->vat_number,
            'indirizzo' => $address?->address,
            'CAP' => $address?->postal_code,
            'città' => $address?->city,
            'provincia' => $address?->province,
            'paese' => $address?->country,
        ] as $field => $value) {
            if (blank($value)) {
                $missing[] = $field;
            }
        }

        if ($missing !== []) {
            $this->error('Dati aziendali mancanti: '.implode(', ', $missing).'.');

            return self::FAILURE;
        }

        if (!app(FatturapaService::class)->verify()) {
            $this->error('Verifica della connessione FatturaPA non riuscita.');

            return self::FAILURE;
        }

        $this->info('Connessione FatturaPA verificata. La verifica non autorizza né certifica gli invii.');

        return self::SUCCESS;
    }
}
