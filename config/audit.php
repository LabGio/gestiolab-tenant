<?php

return [
    /*
    |--------------------------------------------------------------------------
    | DB Audit logging
    |--------------------------------------------------------------------------
    |
    | Logs who did what and when for database changes.
    | - Model events (Eloquent) are always supported.
    | - Raw SQL write logging is optional (can be noisy / sensitive).
    |
    */

    'enabled' => env('AUDIT_ENABLED', true),

    // Logging channel defined in config/logging.php
    'channel' => env('AUDIT_LOG_CHANNEL', 'audit'),

    // DB connection name used to write into audit_logs.
    // Use a separate connection name (even if it points to the same DB) to avoid
    // disturbing the caller connection's lastInsertId() during inserts.
    'db_connection' => env('AUDIT_DB_CONNECTION', env('DB_CONNECTION', 'sqlite') . '_audit'),

    // If true, also logs SQL write queries (insert/update/delete/etc.) via DB::listen
    'log_queries' => env('AUDIT_LOG_QUERIES', true),

    // If true, logs model attributes on create (filtered/masked). Otherwise only model id/type.
    'log_model_attributes_on_create' => env('AUDIT_LOG_MODEL_CREATE_ATTRIBUTES', false),

    // If true, logs model attributes snapshot on delete (filtered/masked).
    'log_model_attributes_on_delete' => env('AUDIT_LOG_MODEL_DELETE_ATTRIBUTES', false),

    // Extra attribute names to always mask in logs.
    'mask_keys' => [
        'password',
        'remember_token',
        'token',
        'api_key',
        'secret',
        'client_secret',
        'access_token',
        'refresh_token',
    ],

    // Models to skip (FQCN strings). Usually keep empty.
    'ignored_models' => [
        // App\\Models\\SomeModel::class,
    ],
];
