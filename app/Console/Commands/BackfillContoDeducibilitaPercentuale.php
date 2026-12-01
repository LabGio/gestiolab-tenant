<?php

namespace App\Console\Commands;

use App\Models\Conto;
use Illuminate\Console\Command;

class BackfillContoDeducibilitaPercentuale extends Command
{
    protected $signature = 'accounting:backfill-conto-deducibilita {value=100 : Percentuale da applicare ai conti esistenti senza valore esplicito} {--dry-run : Mostra quanti record verrebbero aggiornati senza modificare i dati}';

    protected $description = 'Popola la deducibilita percentuale dei conti esistenti';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        $value = round((float) $this->argument('value'), 2);

        if ($value < 0 || $value > 100) {
            $this->error('La percentuale deve essere compresa tra 0 e 100.');

            return self::FAILURE;
        }

        $query = Conto::query()
            ->where(function ($builder) {
                $builder->whereNull('deducibilita_percentuale')
                    ->orWhere('deducibilita_percentuale', 0);
            });

        $count = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("Conti da aggiornare: {$count}");

            return self::SUCCESS;
        }

        $updated = $query->update(['deducibilita_percentuale' => $value]);

        $this->info("Conti aggiornati: {$updated}");

        return self::SUCCESS;
    }
}
