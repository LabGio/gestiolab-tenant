<?php

namespace App\Services;

use RuntimeException;

class AuditDatabaseFailure
{
    public function report(): void
    {
        error_log('Audit database write failed; platform attention required.');

        try {
            $this->withFile(true, function ($file): void {
                $this->write($file, bin2hex(random_bytes(16)));
            });
        } catch (\Throwable) {
            error_log('Unable to persist the audit database failure alert.');
        }
    }

    public function current(): ?string
    {
        return $this->withFile(false, fn ($file) => $this->read($file));
    }

    public function acknowledge(string $token): bool
    {
        return $this->withFile(false, function ($file) use ($token): bool {
            if ($this->read($file) !== $token) {
                return false;
            }

            $this->write($file, '');
            return true;
        }) ?? false;
    }

    private function withFile(bool $create, callable $callback): mixed
    {
        $path = config('audit.failure_file', storage_path('app/private/audit-db-failure'));
        if (!$create && !file_exists($path)) {
            return null;
        }

        $directory = dirname($path);
        if ($create && !is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Impossibile creare la directory della segnalazione audit.');
        }
        $file = fopen($path, $create ? 'c+' : 'r+');
        if ($file === false) {
            throw new RuntimeException('Impossibile aprire la segnalazione audit.');
        }
        try {
            if (!flock($file, LOCK_EX)) {
                throw new RuntimeException('Impossibile bloccare la segnalazione audit.');
            }
            try {
                return $callback($file);
            } finally {
                flock($file, LOCK_UN);
            }
        } finally {
            fclose($file);
        }
    }

    private function read($file): ?string
    {
        rewind($file);
        $token = stream_get_contents($file);
        if ($token === false || ($token !== '' && !preg_match('/\A[a-f0-9]{32}\z/', $token))) {
            throw new RuntimeException('Segnalazione audit non leggibile.');
        }

        return $token !== '' ? $token : null;
    }

    private function write($file, string $token): void
    {
        rewind($file);
        if (!ftruncate($file, 0) || ($token !== '' && fwrite($file, $token) !== strlen($token)) || !fflush($file)) {
            throw new RuntimeException('Impossibile aggiornare la segnalazione audit.');
        }
    }
}
