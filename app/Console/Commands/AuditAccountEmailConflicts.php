<?php

namespace App\Console\Commands;

use App\Services\AccountEmailConflictAudit;
use Illuminate\Console\Command;

class AuditAccountEmailConflicts extends Command
{
    protected $signature = 'accounts:audit-email-conflicts';

    protected $description = 'Conta i conflitti di email tra account, senza mostrare gli indirizzi.';

    public function handle(AccountEmailConflictAudit $audit): int
    {
        $count = $audit->countConflictingEmails();

        if ($count > 0) {
            $this->error("Rilevati {$count} gruppi di email in conflitto. Risolverli prima di applicare l'unicità globale.");

            return self::FAILURE;
        }

        $this->info('Nessun conflitto di email rilevato. L’unicità globale non è ancora applicata.');

        return self::SUCCESS;
    }
}
