<?php

namespace App\Services;

use App\Models\TenantFatturapaSettings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Exception;

/**
 * Servizio per l'integrazione con le API di FatturaPA
 * Gestisce upload, download, e gestione dello stato delle fatture
 */
class FatturapaService
{
    private const API_BASE = 'https://api.fatturapa.com/ws/V10.svc/rest';
    private string $apiBase;
    private string $apiKey;
    private int $tenantId;
    private string $keyVersion;
    private int $timeout = 30;

    private int $httpRetries = 2;
    private int $httpRetrySleepMs = 250;

    public function __construct()
    {
        if (app()->environment('local') && config('local_browser_test.enabled') === true) {
            throw new \RuntimeException('FatturaPA non è disponibile durante il test browser locale.');
        }

        $this->apiBase = (string) config('fatturapa.api_base_url', self::API_BASE);
        $this->timeout = (int) config('fatturapa.timeout', 30);

        $this->httpRetries = (int) config('fatturapa.http.retries', 2);
        $this->httpRetrySleepMs = (int) config('fatturapa.http.retry_sleep_ms', 250);

        $settings = TenantFatturapaSettings::current();
        $this->tenantId = (int) $settings->tenant_id;
        $this->apiKey = (string) $settings->api_key;
        $this->keyVersion = (string) $settings->key_version;
        if ($this->apiKey === '' || $this->keyVersion === '') {
            throw new Exception('Chiave FatturaPA aziendale non configurata.');
        }
    }

    /**
     * Verifica che l'API Key sia valida e attiva
     */
    public function verify(): bool
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)->get(
                $this->url('Verify/{apiKey}')
            );

            return $response->successful() && $response->json() === true;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA Verify error', ['exception' => class_basename($e)]);
            return false;
        }
    }

    /**
     * Ottiene i dati dell'anagrafica associata all'API Key
     */
    public function getAnagrafiche(): ?array
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)->get(
                $this->url('AnagraficaGetByApiKey/{apiKey}')
            );

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning('FatturaPA GetAnagrafiche failed: ' . $response->status());
            return null;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA GetAnagrafiche error', ['exception' => class_basename($e)]);
            return null;
        }
    }

    /**
     * Avvia il processo di upload di una fattura
     * Restituisce i dettagli per l'upload del file XML
     */
    public function uploadStart(string $fileName = ''): ?array
    {
        $this->assertCurrentCredential();
        try {
            $url = empty($fileName)
                ? $this->url('UploadStart/{apiKey}')
                : $this->url('UploadStart1/{apiKey}/{nomeFile}', ['nomeFile' => $fileName]);

            $response = Http::timeout($this->timeout)->get($url);

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning('FatturaPA UploadStart failed: ' . $response->status());
            return null;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA UploadStart error', ['exception' => class_basename($e)]);
            return null;
        }
    }

    /**
     * Carica il contenuto XML della fattura
     * Usa il URL fornito da uploadStart
     */
    public function uploadFile(string $uploadUrl, string $xmlContent, string $fileName): bool
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)
                ->withHeaders([
                    'x-ms-blob-type' => 'BlockBlob',
                    'Content-Type' => 'application/octet-stream'
                ])
                ->put($uploadUrl, $xmlContent);

            if ($response->successful()) {
                Log::info('FatturaPA file uploaded', ['tenant_id' => $this->tenantId]);
                return true;
            }

            Log::warning('FatturaPA uploadFile failed: ' . $response->status());
            return false;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA uploadFile error', ['exception' => class_basename($e)]);
            return false;
        }
    }

    /**
     * Completa l'upload e invia la fattura allo SDI
     */
    public function uploadStop(string $name): bool
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)->get(
                $this->url('UploadStop/{apiKey}/{name}', ['name' => $name])
            );

            if ($response->successful()) {
                Log::info('FatturaPA uploadStop completed', ['tenant_id' => $this->tenantId]);
                return true;
            }

            Log::warning('FatturaPA uploadStop failed: ' . $response->status());
            return false;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA uploadStop error', ['exception' => class_basename($e)]);
            return false;
        }
    }

    /**
     * Completa l'upload senza inviare allo SDI (salvataggio bozza)
     */
    public function uploadStopDraft(string $name): bool
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)->get(
                $this->url('UploadStop1/{apiKey}/{name}', ['name' => $name])
            );

            if ($response->successful()) {
                Log::info('FatturaPA uploadStopDraft completed', ['tenant_id' => $this->tenantId]);
                return true;
            }

            Log::warning('FatturaPA uploadStopDraft failed: ' . $response->status());
            return false;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA uploadStopDraft error', ['exception' => class_basename($e)]);
            return false;
        }
    }

    /**
     * Ottiene la lista di tutti gli eventi (Pool)
     * Contiene lo stato di trasmissione e ricezione delle fatture
     */
    public function getPool(): ?array
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)->get(
                $this->url('Pool/{apiKey}')
            );

            if ($response->successful()) {
                $data = $response->json();
                // Il campo 'Complete' contiene l'URL della struttura dati
                if (isset($data['Complete'])) {
                    return $this->fetchPoolData($data['Complete']);
                }
                return $data;
            }

            Log::warning('FatturaPA getPool failed: ' . $response->status());
            return null;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA getPool error', ['exception' => class_basename($e)]);
            return null;
        }
    }

    /**
     * Ottiene la lista dei documenti (PAAL)
     * Contiene l'elenco di tutti i documenti trasmessi e ricevuti
     */
    public function getPaal(): ?array
    {
        $result = $this->getPaalDetailed();

        if (($result['source'] ?? null) === 'cache') {
            Log::warning('FatturaPA getPaal using cached data', [
                'stored_at' => $result['cache_stored_at'] ?? null,
            ]);
        }

        return $result['data'] ?? null;
    }

    /**
     * Variante di getPaal() che restituisce anche metadati utili per report/diagnosi.
     *
     * @return array{data:?array,source:string,cache_stored_at:?string,error:?array}
     */
    public function getPaalDetailed(): array
    {
        $this->assertCurrentCredential();
        $settings = TenantFatturapaSettings::current();
        $cacheEnabled = (bool) $settings->paal_cache_enabled;
        $cacheMaxStaleSeconds = (int) $settings->paal_cache_max_stale;
        $cacheKey = 'fatturapa.paal.' . $this->tenantId . '.' . $this->keyVersion;

        try {
            $url = $this->url('Paal/{apiKey}');
            $response = $this->getWithRetry($url, 'getPaal');

            if ($response->successful()) {
                $data = $response->json();

                // Il campo 'Complete' contiene l'URL della struttura dati
                if (isset($data['Complete'])) {
                    $completeData = $this->fetchPaalData($data['Complete']);

                    if ($completeData && $cacheEnabled) {
                        Cache::put($cacheKey, [
                            'stored_at' => now()->toIso8601String(),
                            'data' => $completeData,
                        ], now()->addSeconds($cacheMaxStaleSeconds));
                    }

                    return [
                        'data' => $completeData,
                        'source' => 'upstream',
                        'cache_stored_at' => null,
                        'error' => $completeData ? null : [
                            'message' => 'PAAL Complete fetch returned no data',
                            'url' => $this->safeUrlForLogs((string) $data['Complete']),
                        ],
                    ];
                }

                if (is_array($data) && $cacheEnabled) {
                    Cache::put($cacheKey, [
                        'stored_at' => now()->toIso8601String(),
                        'data' => $data,
                    ], now()->addSeconds($cacheMaxStaleSeconds));
                }

                return [
                    'data' => is_array($data) ? $data : null,
                    'source' => 'upstream',
                    'cache_stored_at' => null,
                    'error' => is_array($data) ? null : [
                        'message' => 'PAAL response is not an array',
                    ],
                ];
            }

            $error = [
                'message' => 'HTTP ' . $response->status(),
                'status' => $response->status(),
                'url' => $this->safeUrlForLogs($url),
            ];

            Log::warning('FatturaPA getPaal failed', $error);

            if ($cacheEnabled && $response->status() >= 500) {
                $cached = Cache::get($cacheKey);
                if (is_array($cached) && isset($cached['data']) && is_array($cached['data'])) {
                    return [
                        'data' => $cached['data'],
                        'source' => 'cache',
                        'cache_stored_at' => $cached['stored_at'] ?? null,
                        'error' => $error,
                    ];
                }
            }

            return [
                'data' => null,
                'source' => 'none',
                'cache_stored_at' => null,
                'error' => $error,
            ];
        } catch (ConnectionException $e) {
            $this->assertCurrentCredential();
            $error = [
                'message' => 'Errore nella richiesta PAAL.',
                'exception' => class_basename($e),
            ];

            Log::error('FatturaPA getPaal error', [
                'exception' => class_basename($e),
            ]);

            if ($cacheEnabled) {
                $cached = Cache::get($cacheKey);
                if (is_array($cached) && isset($cached['data']) && is_array($cached['data'])) {
                    return [
                        'data' => $cached['data'],
                        'source' => 'cache',
                        'cache_stored_at' => $cached['stored_at'] ?? null,
                        'error' => $error,
                    ];
                }
            }

            return [
                'data' => null,
                'source' => 'none',
                'cache_stored_at' => null,
                'error' => $error,
            ];
        }
    }

    /**
     * Avvia il download di una fattura ricevuta
     */
    public function downloadStart(string $direzione, string $rowKey): ?array
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)->get(
                $this->url('DownloadStart/{apiKey}/{direzione}/{rowKey}', [
                    'direzione' => $direzione,
                    'rowKey' => $rowKey
                ])
            );

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning('FatturaPA downloadStart failed: ' . $response->status());
            return null;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA downloadStart error', ['exception' => class_basename($e)]);
            return null;
        }
    }

    /**
     * Scarica il file della fattura dal URL di download
     */
    public function downloadFile(string $downloadUrl): ?string
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)->get($downloadUrl);

            if ($response->successful()) {
                return $response->body();
            }

            Log::warning('FatturaPA downloadFile failed: ' . $response->status());
            return null;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA downloadFile error', ['exception' => class_basename($e)]);
            return null;
        }
    }

    /**
     * Ottiene l'URL per il login automatico su FatturaPa
     */
    public function getLoginUrl(): ?string
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)->get(
                $this->url('Login/{apiKey}')
            );

            if ($response->successful()) {
                $data = $response->json();
                return $data['Complete'] ?? null;
            }

            Log::warning('FatturaPA getLoginUrl failed: ' . $response->status());
            return null;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA getLoginUrl error', ['exception' => class_basename($e)]);
            return null;
        }
    }

    /**
     * Ottiene l'elenco dei clienti/fornitori
     */
    public function getClienti(): ?array
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)->get(
                $this->url('AnagraficaClientiFornitori/{apiKey}')
            );

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning('FatturaPA getClienti failed: ' . $response->status());
            return null;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA getClienti error', ['exception' => class_basename($e)]);
            return null;
        }
    }

    /**
     * Ottiene l'anagrafica articoli
     */
    public function getArticoli(): ?array
    {
        $this->assertCurrentCredential();
        try {
            $response = Http::timeout($this->timeout)->get(
                $this->url('AnagraficaArticoli/{apiKey}')
            );

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning('FatturaPA getArticoli failed: ' . $response->status());
            return null;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA getArticoli error', ['exception' => class_basename($e)]);
            return null;
        }
    }

    /**
     * Genera l'URL completo per un endpoint, sostituendo i placeholder
     */
    private function url(string $endpoint, array $params = []): string
    {
        $url = rtrim($this->apiBase, '/') . '/' . ltrim($endpoint, '/');

        // Sostituisci i placeholder
        $url = str_replace('{apiKey}', rawurlencode($this->apiKey), $url);
        foreach ($params as $key => $value) {
            $url = str_replace('{' . $key . '}', urlencode((string)$value), $url);
        }

        return $url;
    }

    /**
     * Fetch dei dati dal URL fornito da Pool
     */
    private function fetchPoolData(string $poolUrl): ?array
    {
        try {
            // The Pool "Complete" URL points to Azure Table Storage.
            // It must be queried with $format=json to get a JSON payload (as in test_notifiche.php).
            $poolUrl = $this->ensureODataJsonFormat($poolUrl);

            $response = $this->getWithRetry($poolUrl, 'fetchPoolData');

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning('FatturaPA fetchPoolData failed', [
                'status' => $response->status(),
                'url' => $this->safeUrlForLogs($poolUrl),
            ]);

            return null;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA fetchPoolData error', [
                'exception' => class_basename($e),
                'url' => $this->safeUrlForLogs($poolUrl),
            ]);
            return null;
        }
    }

    /**
     * Ensures the Azure Table/OData endpoint returns JSON.
     */
    private function ensureODataJsonFormat(string $url): string
    {
        if (str_contains($url, '$format=')) {
            return $url;
        }

        return str_contains($url, '?')
            ? $url . '&$format=json'
            : $url . '?$format=json';
    }

    /**
     * Fetch dei dati dal URL fornito da Paal
     */
    private function fetchPaalData(string $paalUrl): ?array
    {
        try {
            $response = $this->getWithRetry($paalUrl, 'fetchPaalData');

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning('FatturaPA fetchPaalData failed', [
                'status' => $response->status(),
                'url' => $this->safeUrlForLogs($paalUrl),
            ]);

            return null;
        } catch (ConnectionException $e) {
            Log::error('FatturaPA fetchPaalData error', [
                'exception' => class_basename($e),
            ]);
            return null;
        }
    }

    private function getWithRetry(string $url, string $operation): Response
    {
        $attempts = max(1, $this->httpRetries + 1);
        $lastResponse = null;
        $lastException = null;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            $this->assertCurrentCredential();
            try {
                $response = Http::timeout($this->timeout)->get($url);
                $lastResponse = $response;

                if ($response->successful()) {
                    return $response;
                }

                if ($response->status() < 500) {
                    return $response;
                }

                // server error (>=500): retry if there are attempts left
                if ($attempt < $attempts) {
                    usleep($this->retryDelayUs($attempt));
                    continue;
                }

                return $response;
            } catch (ConnectionException $e) {
                $lastException = $e;

                if ($attempt < $attempts) {
                    usleep($this->retryDelayUs($attempt));
                    continue;
                }

                Log::error('FatturaPA HTTP request failed (exception)', [
                    'operation' => $operation,
                    'url' => $this->safeUrlForLogs($url),
                    'exception' => class_basename($e),
                ]);

                throw $e;
            }
        }

        if ($lastResponse instanceof Response) {
            return $lastResponse;
        }

        // Should never happen, but keeps static analyzers happy
        if ($lastException) {
            throw $lastException;
        }

        throw new Exception('FatturaPA HTTP request failed without response');
    }

    private function retryDelayUs(int $attempt): int
    {
        // exponential-ish backoff: base, base*3, base*9 ...
        $multiplier = 1;
        for ($i = 1; $i < $attempt; $i++) {
            $multiplier *= 3;
        }

        return (int) ($this->httpRetrySleepMs * $multiplier * 1000);
    }

    private function safeUrlForLogs(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);
        return is_string($host) ? $host : '[indirizzo non disponibile]';
    }

    private function assertCurrentCredential(): void
    {
        app(TenantContext::class)->assertTenant($this->tenantId);
        $settings = TenantFatturapaSettings::current();
        if (!$settings->key_version || !hash_equals($this->keyVersion, $settings->key_version) || !$settings->getRawOriginal('api_key')) {
            throw new Exception('La chiave FatturaPA aziendale è stata rimossa o sostituita.');
        }
    }

    /**
     * Imposta il timeout per le richieste HTTP
     */
    public function setTimeout(int $seconds): self
    {
        $this->timeout = $seconds;
        return $this;
    }
}
