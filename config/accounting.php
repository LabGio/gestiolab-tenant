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
    | Numerazione documenti: numero iniziale annuale
    |--------------------------------------------------------------------------
    |
    | Permette di impostare il primo progressivo usato per ciascun tipo
    | documento quando non esistono documenti nell'anno corrente.
    | Se DOCNUM_START_YEAR è valorizzato, il numero iniziale personalizzato
    | viene applicato solo per quell'anno; negli altri anni si parte da 1.
    |
    */
    'document_numbering' => [
        'start_year' => env('DOCNUM_START_YEAR'),
        'invoice_start' => env('DOCNUM_INVOICE_START', 1),
        'credit_note_start' => env('DOCNUM_CREDIT_NOTE_START', 1),
        'ddt_start' => env('DOCNUM_DDT_START', 1),
        'quote_start' => env('DOCNUM_QUOTE_START', 1),
        'order_start' => env('DOCNUM_ORDER_START', 1),
    ],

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
        'customer_receivable' => [
            'code' => '1300',
            'name' => 'Crediti v/clienti',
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
