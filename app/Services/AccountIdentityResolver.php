<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\PlatformAccount;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Support\Facades\DB;
use LogicException;

class AccountIdentityResolver
{
    /**
     * @return array{account: User|Worker|Agent|PlatformAccount, guard: string, broker: string}|null
     */
    public function findByEmail(string $email): ?array
    {
        $normalized = DB::selectOne('SELECT LOWER(TRIM(?)) AS email', [$email])->email;
        $type = DB::table('account_email_registry')->where('email', $normalized)->value('account_type');

        if ($type === null) {
            return null;
        }

        [$model, $guard, $broker] = match ($type) {
            'users' => [User::class, 'web', 'users'],
            'workers' => [Worker::class, 'worker', 'workers'],
            'agents' => [Agent::class, 'agent', 'agents'],
            'platform_accounts' => [PlatformAccount::class, 'platform', 'platform'],
            default => throw new LogicException('Tipo di account non valido nel registro email.'),
        };

        $account = $model::query()->where('normalized_account_email', $normalized)->first();
        if (!$account) {
            throw new LogicException('Registro delle email account incoerente.');
        }

        return ['account' => $account, 'guard' => $guard, 'broker' => $broker];
    }
}
