<?php

namespace App\Services;

use InvalidArgumentException;

class TenantFatturapaStorage
{
    public static function path(string $directory, string $fileName): string
    {
        if (!in_array($directory, ['invoices', 'credit-notes', 'receipts', 'pool', 'received', 'test', 'tmp'], true)
            || $fileName === '' || in_array($fileName, ['.', '..'], true)
            || str_contains($fileName, '/') || str_contains($fileName, '\\')
            || str_contains($fileName, "\0")) {
            throw new InvalidArgumentException('Percorso FatturaPA non valido.');
        }

        return 'tenants/' . app(TenantContext::class)->current()->getKey() . '/fatturapa/' . $directory . '/' . $fileName;
    }
}
