<?php

namespace App\Services;

use InvalidArgumentException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use App\Models\CreditNote;
use App\Models\FatturapaNotification;
use App\Models\Invoice;
use App\Models\ReceivedInvoice;

class TenantFatturapaStorage
{
    public static function path(string $directory, string $fileName): string
    {
        if (!in_array($directory, ['test', 'tmp'], true)) {
            throw new InvalidArgumentException('I file FatturaPA richiedono un documento o una notifica.');
        }

        return self::build($directory, null, $fileName);
    }

    public static function documentPath(string $directory, string $fileName, Model $document): string
    {
        $type = match (true) {
            $document instanceof Invoice && in_array($directory, ['invoices', 'receipts'], true) => 'invoice',
            $document instanceof CreditNote && in_array($directory, ['credit-notes', 'receipts'], true) => 'credit-note',
            $document instanceof FatturapaNotification && $directory === 'pool' => 'notification',
            default => throw new InvalidArgumentException('Tipo di documento FatturaPA non valido.'),
        };
        app(TenantContext::class)->assertTenant((int) $document->tenant_id);
        $id = $document->getKey();
        if (!is_int($id) || $id <= 0) {
            throw new InvalidArgumentException('Documento FatturaPA non salvato.');
        }

        return self::build($directory, $type.'-'.$id, $fileName);
    }

    public static function receivedPath(string $fileName, string $key): string
    {
        if ($key === '') {
            throw new InvalidArgumentException('Chiave della fattura ricevuta mancante.');
        }

        return self::build('received', 'key-'.hash('sha256', $key), $fileName);
    }

    public static function assertDocumentPath(string $path, string $directory, Model $document): void
    {
        $file = basename($path);
        if (!self::validFileName($file) || $path !== self::documentPath($directory, $file, $document)) {
            throw new AuthorizationException('Percorso FatturaPA non autorizzato per questo documento.');
        }
    }

    public static function assertReceivedPath(string $path, ReceivedInvoice $invoice): void
    {
        app(TenantContext::class)->assertTenant((int) $invoice->tenant_id);
        $file = basename($path);
        if (!self::validFileName($file) || !$invoice->fatturapa_key || $path !== self::receivedPath($file, $invoice->fatturapa_key)) {
            throw new AuthorizationException('Percorso FatturaPA non autorizzato per questa fattura ricevuta.');
        }
    }

    private static function build(string $directory, ?string $owner, string $fileName): string
    {
        if (!self::validFileName($fileName)) {
            throw new InvalidArgumentException('Percorso FatturaPA non valido.');
        }

        $path = 'tenants/' . app(TenantContext::class)->current()->getKey() . '/fatturapa/' . $directory
            . ($owner ? '/'.$owner : '') . '/' . $fileName;
        TenantPrivateStorage::assertNoSymlinks('local', $path);

        return $path;
    }

    private static function validFileName(string $fileName): bool
    {
        return $fileName !== '' && !in_array($fileName, ['.', '..'], true)
            && !str_contains($fileName, '/') && !str_contains($fileName, '\\')
            && !str_contains($fileName, "\0");
    }
}
