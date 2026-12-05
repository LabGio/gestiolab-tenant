<?php

namespace App\Services;

use Illuminate\Auth\Access\AuthorizationException;

class TenantCompanyLogo
{
    public static function directory(): string
    {
        return 'company-logos/tenant-'.app(TenantContext::class)->current()->getKey();
    }

    public static function diskPath(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        $relative = str_starts_with($path, 'storage/') ? substr($path, 8) : $path;
        $file = basename($relative);
        $legacy = ltrim($path, '/');
        $legacy = str_starts_with($legacy, 'storage/') ? substr($legacy, 8) : $legacy;
        if ($legacy === 'company-logos/'.basename($legacy) || preg_match('/\Ahttps?:\/\//i', $path)) {
            return null;
        }

        if ($relative !== self::directory().'/'.$file || $file === '' || in_array($file, ['.', '..'], true)
            || str_contains($file, '\\') || str_contains($file, "\0")) {
            throw new AuthorizationException('Percorso logo non autorizzato per questa azienda.');
        }

        return $relative;
    }

    public static function routeFile(string $path): string
    {
        return substr($path, strlen('company-logos/'));
    }
}
