<?php

use App\Models\CompanySetting;

return [
    /*
    |--------------------------------------------------------------------------
    | Regime contabile di default (fallback)
    |--------------------------------------------------------------------------
    |
    | Il regime è configurabile a livello azienda (company_settings.regime_contabile).
    | Questo valore serve come default/fallback e per ambienti mono-azienda.
    |
    | Valori supportati:
    | - semplificata (principio di cassa: NO partita doppia automatica)
    | - ordinaria   (principio di competenza: partita doppia automatica)
    */
    'default_regime' => env('ACCOUNTING_DEFAULT_REGIME', CompanySetting::REGIME_SEMPLIFICATA),

    /*
    |--------------------------------------------------------------------------
    | Conti minimi di sistema (estendibile)
    |--------------------------------------------------------------------------
    |
    | Codici suggeriti, non vincolanti. In assenza di un piano dei conti già
    | popolato, il service crea automaticamente questi conti per poter generare
    | le scritture base delle fatture passive e dei pagamenti.
    */
    'system_accounts' => [
        'supplier_payable' => [
            'code' => '2000',
            'name' => 'Debiti v/fornitori',
            'type' => 'liability',
        ],
        'vat_credit' => [
            'code' => '1400',
            'name' => 'IVA a credito',
            'type' => 'asset',
        ],
        'purchases_expense' => [
            'code' => '6000',
            'name' => 'Acquisti / Costi merci',
            'type' => 'expense',
        ],
        'bank' => [
            'code' => '1000',
            'name' => 'Banca c/c',
            'type' => 'asset',
        ],
        'cash' => [
            'code' => '1010',
            'name' => 'Cassa',
            'type' => 'asset',
        ],
    ],
];
