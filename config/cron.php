<?php

declare(strict_types=1);

return [
    'token' => env('CRON_HTTP_TOKEN', ''),
    'base_path' => trim((string) env('CRON_HTTP_BASE_PATH', parse_url((string) env('APP_URL', ''), PHP_URL_PATH) ?: ''), '/'),
];
