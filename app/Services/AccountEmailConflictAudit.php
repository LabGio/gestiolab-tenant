<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class AccountEmailConflictAudit
{
    public function countConflictingEmails(): int
    {
        $accounts = $this->emailQuery('users');

        foreach (['workers', 'agents', 'platform_accounts'] as $table) {
            $accounts->unionAll($this->emailQuery($table));
        }

        $conflicts = DB::query()
            ->fromSub($accounts, 'account_emails')
            ->select('normalized_email')
            ->groupBy('normalized_email')
            ->havingRaw('COUNT(*) > 1');

        return DB::query()->fromSub($conflicts, 'email_conflicts')->count();
    }

    private function emailQuery(string $table): Builder
    {
        return DB::table($table)
            ->selectRaw('LOWER(TRIM(email)) AS normalized_email')
            ->whereNotNull('email');
    }
}
