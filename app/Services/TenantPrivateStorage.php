<?php

namespace App\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

class TenantPrivateStorage
{
    public static function assertNoSymlinks(string $disk, string $path): void
    {
        if (!in_array($disk, ['local', 'signatures'], true)
            || $path === '' || str_starts_with($path, '/')
            || str_contains($path, '\\') || str_contains($path, "\0")) {
            throw new InvalidArgumentException('Percorso storage privato non valido.');
        }

        $parts = explode('/', $path);
        if (in_array('', $parts, true) || in_array('.', $parts, true) || in_array('..', $parts, true)) {
            throw new InvalidArgumentException('Percorso storage privato non valido.');
        }

        $current = rtrim(Storage::disk($disk)->path(''), '/\\');
        if ($current === '') {
            throw new InvalidArgumentException('Radice storage privato non valida.');
        }

        foreach (array_merge([''], $parts) as $part) {
            if ($part !== '') {
                $current .= DIRECTORY_SEPARATOR.$part;
            }
            clearstatcache(true, $current);
            if (is_link($current)) {
                throw new AuthorizationException('Symlink non consentito nello storage privato.');
            }
        }
    }
}
