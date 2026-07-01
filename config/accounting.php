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
    | La generazione contabile interna resta sempre completa; questo flag governa
    | soprattutto la presentazione dei dati per la modalita semplificata.
    |
    | Valori supportati:
    | - semplificata (nasconde la partita doppia nell'interfaccia)
    | - ordinaria   (mostra integralmente la partita doppia)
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
            'code' => '0200100001',
            'name' => 'Debiti v/fornitori',
            'type' => 'liability',
        ],
        'vat_credit' => [
            'code' => '0100300001',
            'name' => 'IVA a credito',
            'type' => 'asset',
        ],
        'split_payment_vat' => [
            'code' => '0100300002',
            'name' => 'IVA split payment da stornare',
            'type' => 'asset',
        ],
        'vat_debit' => [
            'code' => '0200200001',
            'name' => 'IVA a debito',
            'type' => 'liability',
        ],
        'customer_receivable' => [
            'code' => '0100200001',
            'name' => 'Crediti v/clienti',
            'type' => 'asset',
        ],
        'sales_revenue' => [
            'code' => '0400100001',
            'name' => 'Ricavi da vendite',
            'type' => 'revenue',
        ],
        'purchases_expense' => [
            'code' => '0300100001',
            'name' => 'Acquisti / Costi merci',
            'type' => 'expense',
        ],
        'bank' => [
            'code' => '0100100001',
            'name' => 'Banca c/c',
            'type' => 'asset',
        ],
        'cash' => [
            'code' => '0100100002',
            'name' => 'Cassa',
            'type' => 'asset',
        ],
    ],
];
