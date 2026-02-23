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

    'api_key' => env('FATTURAPA_API_KEY', ''),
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
    | PAAL Cache Fallback
    |--------------------------------------------------------------------------
    |
    | Se l'endpoint PAAL fallisce, possiamo usare l'ultimo PAAL valido
    | per continuare download/process senza bloccare l'operatività.
    |
    */
    'paal_cache' => [
        'enabled' => env('FATTURAPA_PAAL_CACHE_ENABLED', true),
        'max_stale_seconds' => env('FATTURAPA_PAAL_CACHE_MAX_STALE', 3600),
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
    | Polling Configuration
    |--------------------------------------------------------------------------
    |
    | Configurazione per il polling automatico delle notifiche
    |
    */
    'polling' => [
        'enabled' => env('FATTURAPA_POLLING_ENABLED', true),
        'interval' => env('FATTURAPA_POLLING_INTERVAL', 300), // secondi
        'timezone' => env('FATTURAPA_POLLING_TIMEZONE', 'Europe/Rome'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Passive Invoice Configuration
    |--------------------------------------------------------------------------
    |
    | Configurazione per la fatturazione passiva
    |
    */
    'passive' => [
        'enabled' => env('FATTURAPA_PASSIVE_ENABLED', true),
        'auto_download' => env('FATTURAPA_PASSIVE_AUTO_DOWNLOAD', true),
        'auto_process' => env('FATTURAPA_PASSIVE_AUTO_PROCESS', false),
        'archive_after_days' => env('FATTURAPA_PASSIVE_ARCHIVE_DAYS', 90),
    ],

    /*
    |--------------------------------------------------------------------------
    | Product Matching (passive invoices)
    |--------------------------------------------------------------------------
    |
    | Soglia di confidence (0-100) per creare automaticamente un alias
    | fornitore->prodotto tramite fuzzy matching.
    |
    */
    'product_matching' => [
        'threshold' => (float) env('FATTURAPA_PRODUCT_MATCH_THRESHOLD', 80),
        'cache_ttl_seconds' => (int) env('FATTURAPA_PRODUCT_MATCH_CACHE_TTL', 300),
    ],

    /*
    |--------------------------------------------------------------------------
    | Email Notifications
    |--------------------------------------------------------------------------
    |
    | Notifiche email per gli stati delle fatture
    |
    */
    'notifications' => [
        'enabled' => env('FATTURAPA_NOTIFICATIONS_ENABLED', false),
        'email' => env('FATTURAPA_NOTIFICATION_EMAIL', ''),
        'events' => [
            'sent' => true,
            'accepted' => true,
            'rejected' => true,
            'notified' => true,
        ],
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

    /*
    |--------------------------------------------------------------------------
    | XML Generation (manual review)
    |--------------------------------------------------------------------------
    |
    | Impostazioni per la generazione del file XML (prima dell'invio automatico).
    | I dati aziendali NON vengono presi da env: devono essere presenti in CompanySetting.
    |
    */
    'xml' => [
        'versione' => env('FATTURAPA_XML_VERSIONE', 'FPR12'),
        'progressivo_invio' => env('FATTURAPA_XML_PROGRESSIVO_INVIO', '00001'),
        'default_codice_destinatario' => env('FATTURAPA_XML_CODICE_DESTINATARIO', '0000000'),
        'natura_when_zero' => env('FATTURAPA_XML_NATURA_ZERO', 'N2.2'),
        'sistema_emittente' => env('FATTURAPA_XML_SISTEMA_EMITTENTE', ''),
    ],
];
