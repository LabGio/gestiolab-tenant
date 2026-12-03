<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\PlatformAccount;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Auth\Passwords\DatabaseTokenRepository;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use LogicException;

class AccountPasswordTokenRepository extends DatabaseTokenRepository
{
    public function create(CanResetPassword $user)
    {
        [$email, $type, $id] = $this->accountIdentity($user);
        $this->deleteExisting($user);
        $token = $this->createNewToken();

        $this->getTable()->insert($this->getPayload($email, $token) + [
            'account_type' => $type,
            'account_id' => $id,
        ]);

        return $token;
    }

    protected function deleteExisting(CanResetPassword $user)
    {
        return $this->accountTokens($user)->delete();
    }

    public function exists(CanResetPassword $user, #[\SensitiveParameter] $token)
    {
        $record = (array) $this->accountTokens($user)->first();

        return $record
            && !$this->tokenExpired($record['created_at'])
            && $this->hasher->check($token, $record['token']);
    }

    public function recentlyCreatedToken(CanResetPassword $user)
    {
        $record = (array) $this->accountTokens($user)->first();

        return $record && $this->tokenRecentlyCreated($record['created_at']);
    }

    private function accountTokens(CanResetPassword $user): Builder
    {
        [$email, $type, $id] = $this->accountIdentity($user);

        return $this->getTable()
            ->where('email', $email)
            ->where('account_type', $type)
            ->where('account_id', $id);
    }

    private function accountIdentity(CanResetPassword $user): array
    {
        if (!$user instanceof User && !$user instanceof Worker
            && !$user instanceof Agent && !$user instanceof PlatformAccount) {
            throw new LogicException('Tipo di account non supportato per il recupero password.');
        }

        /** @var Model $user */
        $id = $user->getKey();
        if ($id === null) {
            throw new LogicException('Il recupero password richiede un account salvato.');
        }

        $normalized = $this->getConnection()->selectOne(
            'SELECT LOWER(TRIM(?)) AS normalized_email',
            [$user->getEmailForPasswordReset()],
        );

        return [$normalized->normalized_email, $user->getTable(), $id];
    }
}
