<?php

namespace App\Support;

use RuntimeException;

class TenantTransitionLock
{
    public const MESSAGE = 'Funzioni aziendali sospese durante la conversione multi-tenant.';

    public static function deny(): never
    {
        throw new RuntimeException(self::MESSAGE);
    }

    public function checkBusinessOperation(): void
    {
        self::deny();
    }
}
