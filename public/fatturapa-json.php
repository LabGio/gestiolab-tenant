<?php

declare(strict_types=1);

use App\Services\FatturapaService;
use Illuminate\Http\Request;

$projectRoot = dirname(__DIR__);

require $projectRoot . '/vendor/autoload.php';

$app = require $projectRoot . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$request = Request::capture();

$jsonResponse = static function (mixed $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
};

$isHttps = $request->isSecure() || strtolower((string) $request->headers->get('X-Forwarded-Proto', '')) === 'https';
if (!$isHttps) {
    $jsonResponse(['error' => 'HTTPS richiesto.'], 403);
}

$configuredToken = (string) config('cron.token', '');
if ($configuredToken === '') {
    $jsonResponse(['error' => 'CRON_HTTP_TOKEN non configurato.'], 503);
}

$providedToken = (string) ($request->headers->get('X-Cron-Token') ?? $request->query('token', ''));
if ($providedToken === '' || !hash_equals($configuredToken, $providedToken)) {
    $jsonResponse(['error' => 'Token non valido.'], 403);
}

try {
    app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
} catch (RuntimeException $exception) {
    $jsonResponse(['error' => $exception->getMessage()], 503);
}

$source = strtolower(trim((string) $request->query('source', 'anagrafiche')));
$apiKey = trim((string) ($request->headers->get('X-Fatturapa-Api-Key') ?? $request->query('api_key', '')));

try {
    $service = new FatturapaService($apiKey);

    $payload = match ($source) {
        'anagrafiche' => $service->getAnagrafiche(),
        'pool' => $service->getPool(),
        'paal' => $service->getPaal(),
        default => null,
    };

    if ($payload === null && !in_array($source, ['anagrafiche', 'pool', 'paal'], true)) {
        $jsonResponse([
            'error' => 'Source non supportata.',
            'supported' => ['anagrafiche', 'pool', 'paal'],
        ], 422);
    }

    if ($payload === null) {
        $jsonResponse([
            'error' => 'Nessun dato restituito da FatturaPA.',
            'source' => $source,
        ], 502);
    }

    $jsonResponse($payload);
} catch (Throwable $e) {
    $jsonResponse([
        'error' => $e->getMessage(),
        'source' => $source,
    ], 500);
}
