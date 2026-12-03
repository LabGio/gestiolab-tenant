<?php

namespace App\Models\Concerns;

use RuntimeException;

trait HasGlobalAccountEmail
{
    public function save(array $options = []): bool
    {
        if ($this->exists && !$this->isDirty('email')) {
            return parent::save($options);
        }

        $connection = $this->getConnection();

        return $connection->transaction(function () use ($connection, $options): bool {
            $newEmail = $this->normalizeAccountEmail($this->getAttribute('email'));
            $oldEmail = $this->exists
                ? $this->normalizeAccountEmail($this->originalAccountEmail())
                : null;

            if ($oldEmail !== $newEmail) {
                $connection->table('account_email_registry')->insert([
                    'email' => $newEmail,
                    'account_type' => $this->getTable(),
                ]);
            }

            if (!parent::save($options)) {
                throw new RuntimeException('Impossibile salvare l’account.');
            }

            if ($oldEmail !== null && $oldEmail !== $newEmail) {
                $this->releaseAccountEmail($oldEmail);
            }

            return true;
        });
    }

    public function delete()
    {
        if (!$this->exists) {
            return parent::delete();
        }

        return $this->getConnection()->transaction(function () {
            $normalizedEmail = $this->normalizeAccountEmail($this->originalAccountEmail());
            $deleted = parent::delete();

            if ($deleted) {
                $this->releaseAccountEmail($normalizedEmail);
            }

            return $deleted;
        });
    }

    private function originalAccountEmail(): mixed
    {
        return $this->getRawOriginal('email')
            ?? $this->newQuery()->whereKey($this->getKey())->value('email');
    }

    private function normalizeAccountEmail(mixed $email): string
    {
        if (!is_string($email) || trim($email) === '') {
            throw new RuntimeException('L’account deve avere un’email valida.');
        }

        $result = $this->getConnection()->selectOne('SELECT LOWER(TRIM(?)) AS normalized_email', [$email]);

        return $result->normalized_email;
    }

    private function releaseAccountEmail(string $email): void
    {
        $deleted = $this->getConnection()->table('account_email_registry')
            ->where('email', $email)
            ->where('account_type', $this->getTable())
            ->delete();

        if ($deleted !== 1) {
            throw new RuntimeException('Registro delle email account incoerente.');
        }
    }
}
