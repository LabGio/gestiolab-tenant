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
];
