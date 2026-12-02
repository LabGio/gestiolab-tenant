<?php

namespace App\Support;

use Illuminate\Database\QueryException;

class PolymorphicDeleteConstraint
{
    public static function matches(QueryException $exception, array $references): bool
    {
        if (($exception->errorInfo[1] ?? null) !== 1451) {
            return false;
        }

        foreach ($references as $reference) {
            $name = 'tenant_poly_fk_' . substr(hash('sha256', $reference), 0, 16);
            if (str_contains($exception->errorInfo[2] ?? '', "`$name`")) {
                return true;
            }
        }

        return false;
    }
}
