<?php

namespace App\Services;

use App\Models\Ddt;
use App\Models\WorkOrder;
use Illuminate\Auth\Access\AuthorizationException;

class TenantSignatureStorage
{
    public static function ddt(Ddt $ddt, string $kind, string $path): string
    {
        if (!in_array($kind, ['driver', 'recipient'], true)) {
            throw new AuthorizationException('Tipo di firma non autorizzato.');
        }

        app(TenantContext::class)->assertTenant((int) $ddt->tenant_id);
        return self::validate($path, 'tenant-'.$ddt->tenant_id.'/ddt/', 'ddt_'.$ddt->id.'_'.$kind.'_');
    }

    public static function workOrder(WorkOrder $workOrder, string $path): string
    {
        app(TenantContext::class)->assertTenant((int) $workOrder->tenant_id);
        return self::validate($path, 'tenant-'.$workOrder->tenant_id.'/workorder/', 'wo_'.$workOrder->id.'_');
    }

    private static function validate(string $path, string $directory, string $filePrefix): string
    {
        $file = basename($path);
        if ($path !== $directory.$file || !str_starts_with($file, $filePrefix)
            || !str_ends_with($file, '.png') || str_contains($file, '\\') || str_contains($file, "\0")) {
            throw new AuthorizationException('Percorso firma non autorizzato per questo documento.');
        }

        TenantPrivateStorage::assertNoSymlinks('signatures', $path);

        return $path;
    }
}
