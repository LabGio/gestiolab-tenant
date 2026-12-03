<?php

return [
    /*
    |--------------------------------------------------------------------------
    | FatturaPA Configuration
    |--------------------------------------------------------------------------
    |
    | Configurazione per l'integrazione con le API di FatturaPA
    |
    */

    'api_base_url' => env('FATTURAPA_API_BASE', 'https://api.fatturapa.com/ws/V10.svc/rest'),

    /*
    |--------------------------------------------------------------------------
    | Timeout Configuration
    |--------------------------------------------------------------------------
    */
    'timeout' => env('FATTURAPA_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | HTTP Retry Configuration
    |--------------------------------------------------------------------------
    |
    | Alcune chiamate (es. PAAL) possono fallire con 5xx temporanei.
    | Queste impostazioni permettono retry con backoff.
    |
    */
    'http' => [
        'retries' => env('FATTURAPA_HTTP_RETRIES', 2),
        'retry_sleep_ms' => env('FATTURAPA_HTTP_RETRY_SLEEP_MS', 250),
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage Configuration
    |--------------------------------------------------------------------------
    |
    | Cartelle dove salvare i file XML e le ricevute
    |
    */
    'storage' => [
        'invoices' => 'fatturapa/invoices',
        'receipts' => 'fatturapa/receipts',
        'received' => 'fatturapa/received',
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Settings
    |--------------------------------------------------------------------------
    */
    'defaults' => [
        'vat_rate' => 22,
        'unit_of_measure' => 'PZ',
        'document_type' => 'TD01', // Fattura
    ],

];
