<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'fatturazione' => [
        'mode' => env('FATTURAZIONE_MODE', 'download'), // 'download' or 'api'
        'api_url' => env('FATTURAZIONE_API_URL', null),
        'api_key' => env('FATTURAZIONE_API_KEY', null),
        'id_trasmittente' => env('FATTURAZIONE_ID_TRASMITTENTE', null),
        'seller_vat' => env('FATTURAZIONE_SELLER_VAT', null),
        'seller_address' => env('FATTURAZIONE_SELLER_ADDRESS', null),
        'seller_cap' => env('FATTURAZIONE_SELLER_CAP', null),
        'seller_city' => env('FATTURAZIONE_SELLER_CITY', null),
        'seller_province' => env('FATTURAZIONE_SELLER_PROVINCE', null),
        'seller_country' => env('FATTURAZIONE_SELLER_COUNTRY', 'IT'),
        'default_codice_destinatario' => env('FATTURAZIONE_CODICE_DESTINATARIO', '0000000'),
        'natura_when_zero' => env('FATTURAZIONE_NATURA_ZERO', 'N2'),
        'sistema_emittente' => env('FATTURAZIONE_SISTEMA_EMITTENTE', null),
    ],

];
