<?php

namespace App\Support;

class ItalianTaxId
{
    public static function normalizeVat(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $vat = strtoupper(trim($value));
        $vat = preg_replace('/\s+/', '', $vat);
        $vat = preg_replace('/^IT/', '', $vat);
        $vat = preg_replace('/\D+/', '', $vat);

        return $vat !== '' ? $vat : null;
    }

    public static function normalizeTaxCode(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $taxCode = strtoupper(trim($value));
        $taxCode = preg_replace('/\s+/', '', $taxCode);
        $taxCode = preg_replace('/[-._]+/', '', $taxCode);
        $taxCode = preg_replace('/[^A-Z0-9]+/', '', $taxCode);

        return $taxCode !== '' ? $taxCode : null;
    }
}
