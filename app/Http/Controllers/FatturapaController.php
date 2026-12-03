<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\FatturapaNotification;
use App\Models\CompanySetting;
use App\Services\FatturapaService;
use App\Services\FatturaXmlGenerator;
use App\Services\FatturaXmlPreflightService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;

class FatturapaController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    private function service(): FatturapaService
    {
        return new FatturapaService();
    }

    /**
     * Mostra il dashboard FatturaPA
     */
    public function dashboard(): RedirectResponse
    {
        return redirect()->route('invoices.index', ['fatturapa' => 'sent_any']);
    }

    public function jsonTest(Request $request): JsonResponse
    {
        $source = strtolower(trim((string) $request->query('source', 'anagrafiche')));
        if ($request->headers->has('X-Fatturapa-Api-Key') || $request->query->has('api_key')) {
            return response()->json(['error' => 'Le chiavi sono gestite esclusivamente dalla piattaforma.'], 422);
        }

        try {
            $service = $this->service();

            $payload = match ($source) {
                'anagrafiche' => $service->getAnagrafiche(),
                'pool' => $service->getPool(),
                'paal' => $service->getPaal(),
                default => null,
            };

            if ($payload === null && !in_array($source, ['anagrafiche', 'pool', 'paal'], true)) {
                return response()->json([
                    'error' => 'Source non supportata.',
                    'supported' => ['anagrafiche', 'pool', 'paal'],
                ], 422, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }

            if ($payload === null) {
                return response()->json([
                    'error' => 'Nessun dato restituito da FatturaPA.',
                    'source' => $source,
                ], 502, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }

            return response()->json($this->sanitizeDiagnosticPayload($payload), 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            Log::error('Errore diagnostica FatturaPA', ['exception' => class_basename($e)]);
            return response()->json([
                'error' => 'Impossibile eseguire la diagnostica FatturaPA.',
                'source' => $source,
            ], 500, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
    }

    private function sanitizeDiagnosticPayload(mixed $value): mixed
    {
        if (is_array($value)) {
            $result = [];
            foreach ($value as $key => $item) {
                if (is_string($key) && preg_match('/api[_-]?key|secret|password|token|^sas$/i', $key)) {
                    continue;
                }
                $result[$key] = $this->sanitizeDiagnosticPayload($item);
            }
            return $result;
        }

        if (is_string($value)) {
            $key = (string) \App\Models\TenantFatturapaSettings::current()->api_key;
            $value = $key !== '' ? str_replace([$key, rawurlencode($key), urlencode($key)], '[hidden]', $value) : $value;
            if (filter_var($value, FILTER_VALIDATE_URL)) {
                $value = strtok($value, '?#');
            }
        }
        return $value;
    }

    /**
     * Mostra il form di invio per una fattura
     */
    public function sendForm(Invoice $invoice): View|RedirectResponse
    {
        if (!(bool) app(\App\Services\TenantFeatures::class)->enabled('fatturapa_send')) {
            return redirect()
                ->route('invoices.show', $invoice)
                ->with('warning', 'Invio a FatturaPA disabilitato in configurazione.');
        }

        if (!$invoice->canSendToFatturapa()) {
            return redirect()
                ->route('fatturapa.show', $invoice)
                ->with('warning', 'Questa fattura è già stata inviata a FatturaPA');
        }

        return redirect()
            ->route('invoices.show', $invoice)
            ->with('info', 'Invia la fattura da questa pagina (sezione FatturaPA).');
    }

    /**
     * Invia la fattura a FatturaPA
     */
    public function send(Request $request, Invoice $invoice): RedirectResponse
    {
        if (!(bool) app(\App\Services\TenantFeatures::class)->enabled('fatturapa_send')) {
            return redirect()
                ->route('invoices.show', $invoice)
                ->with('warning', 'Invio a FatturaPA disabilitato in configurazione.');
        }
        $invoice->assertDocumentIssued();

        if (!$invoice->canSendToFatturapa()) {
            return redirect()
                ->route('invoices.show', $invoice)
                ->with('warning', 'Questa fattura è già stata inviata a FatturaPA');
        }

        try {
            $service = $this->service();

            $company = CompanySetting::activeOrFirst();
            $preflightErrors = app(FatturaXmlPreflightService::class)->validateInvoice($invoice, $company);
            if (!empty($preflightErrors)) {
                return redirect()
                    ->back()
                    ->with('error_html', $this->buildXmlValidationErrorHtml(
                        $preflightErrors,
                        'Impossibile inviare la fattura a FatturaPA: dati XML incompleti o non validi.'
                    ));
            }

            // Verifica API Key
            if (!$service->verify()) {
                return redirect()
                    ->back()
                    ->with('error', 'Impossibile connettersi a FatturaPA. Verificare la configurazione.');
            }

            // Genera il file XML
            $generator = new FatturaXmlGenerator($invoice);
            $xmlContent = $generator->generate();
            $fileName = $generator->getFileName();

            // Avvia l'upload
            $uploadStartData = $service->uploadStart($fileName);
            if (!$uploadStartData) {
                throw new \Exception('Impossibile avviare l\'upload a FatturaPA');
            }

            // Carica il file
            if (!isset($uploadStartData['Complete'])) {
                throw new \Exception('Risposta incompleta da FatturaPA');
            }

            $uploadUrl = $uploadStartData['Complete'];
            if (!$service->uploadFile($uploadUrl, $xmlContent, $fileName)) {
                throw new \Exception('Errore durante il caricamento del file XML');
            }

            // Salva il file XML localmente
            $xmlPath = \App\Services\TenantFatturapaStorage::path('invoices', $fileName);
            Storage::disk('local')->put($xmlPath, $xmlContent);

            // Completa l'upload
            if (!$service->uploadStop($uploadStartData['Name'] ?? $fileName)) {
                throw new \Exception('Errore nel completamento dell\'upload');
            }

            if ($invoice->isDiscardedByFatturapa()) {
                $this->resetInvoiceFatturapaStateForResubmission($invoice);
            }

            // Aggiorna lo status della fattura
            $invoice->update([
                'fatturapa_key' => $uploadStartData['Name'] ?? $fileName,
                'fatturapa_status' => 'sent',
                'fatturapa_sent_at' => now(),
                'fatturapa_xml_path' => $xmlPath,
                'fatturapa_error_message' => null,
                'fatturapa_error_details' => null,
            ]);

            Log::info('Fattura inviata a FatturaPA', [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'fatturapa_key' => $invoice->fatturapa_key,
            ]);

            return redirect()
                ->route('invoices.show', $invoice)
                ->with('success', 'Fattura inviata con successo a FatturaPA');

        } catch (\Exception $e) {
            Log::error('Errore durante l\'invio della fattura a FatturaPA', [
                'invoice_id' => $invoice->id,
                'error' => $e->getMessage(),
            ]);

            $invoice->update([
                'fatturapa_status' => 'error',
                'fatturapa_error_message' => $e->getMessage(),
                'fatturapa_error_details' => json_encode([
                    'timestamp' => now(),
                    'trace' => class_basename($e),
                ]),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore durante l\'invio: ' . $e->getMessage());
        }
    }

    /**
     * Mostra lo stato di una fattura
     */
    public function show(Invoice $invoice): RedirectResponse
    {
        return redirect()->route('invoices.show', $invoice);
    }

    /**
     * Controlla lo stato della fattura presso FatturaPA
     */
    public function checkStatus(Invoice $invoice): RedirectResponse
    {
        try {
            if (!$invoice->isSentToFatturapa()) {
                return redirect()
                    ->back()
                    ->with('warning', 'Fattura non inviata a FatturaPA');
            }

            $service = $this->service();

            // Recupera i dati dal Pool
            $poolData = $service->getPool();

            if (!$poolData) {
                return redirect()
                    ->back()
                    ->with('warning', 'Impossibile recuperare lo stato da FatturaPA');
            }

            // Cerca la fattura nel pool
            $this->updateInvoiceStatusFromPool($invoice, $poolData);

            return redirect()
                ->back()
                ->with('success', 'Stato aggiornato');

        } catch (\Exception $e) {
            Log::error('Errore nel check dello stato', [
                'invoice_id' => $invoice->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nel recupero dello stato');
        }
    }

    private function buildXmlValidationErrorHtml(array $errors, string $title): string
    {
        $items = '';
        foreach (array_unique($errors) as $error) {
            $items .= '<li>' . htmlspecialchars((string) $error, ENT_QUOTES, 'UTF-8') . '</li>';
        }

        return '<div class="fw-bold mb-1">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</div>'
            . '<div class="mb-2">Controlla questi campi prima di riprovare:</div>'
            . '<ul class="mb-0">' . $items . '</ul>';
    }

    private function resetInvoiceFatturapaStateForResubmission(Invoice $invoice): void
    {
        $invoice->update([
            'fatturapa_key' => null,
            'fatturapa_status' => null,
            'fatturapa_sent_at' => null,
            'fatturapa_accepted_at' => null,
            'fatturapa_notified_at' => null,
            'fatturapa_error_message' => null,
            'fatturapa_error_details' => null,
            'fatturapa_xml_path' => null,
            'fatturapa_receipt_path' => null,
        ]);
    }

    /**
     * Scarica il file XML della fattura
     */
    public function downloadXml(Invoice $invoice)
    {
        if (!$invoice->fatturapa_xml_path || !Storage::disk('local')->exists($invoice->fatturapa_xml_path)) {
            return redirect()
                ->back()
                ->with('error', 'File XML non disponibile');
        }

        $fullPath = storage_path('app/' . ltrim($invoice->fatturapa_xml_path, '/'));

        return response()->download(
            $fullPath,
            'Fattura_' . $invoice->invoice_number . '.xml',
            ['Content-Type' => 'application/xml']
        );
    }

    /**
     * Scarica la ricevuta di trasmissione da FatturaPA
     */
    public function downloadReceipt(Invoice $invoice)
    {
        try {
            if (!$invoice->isSentToFatturapa()) {
                return redirect()
                    ->back()
                    ->with('error', 'Fattura non inviata a FatturaPA');
            }

            $service = $this->service();

            // Avvia il download dalla direzione 'invio'
            $downloadStartData = $service->downloadStart('invio', $invoice->fatturapa_key);

            if (!$downloadStartData || !isset($downloadStartData['Complete'])) {
                return redirect()
                    ->back()
                    ->with('error', 'Impossibile scaricare la ricevuta');
            }

            $fileContent = $service->downloadFile($downloadStartData['Complete']);

            if (!$fileContent) {
                return redirect()
                    ->back()
                    ->with('error', 'Errore durante il download');
            }

            // Salva il file localmente
            $receiptPath = \App\Services\TenantFatturapaStorage::path('receipts', 'Ricevuta_' . $invoice->invoice_number . '.xml');
            Storage::disk('local')->put($receiptPath, $fileContent);

            $invoice->update(['fatturapa_receipt_path' => $receiptPath]);

            return response()->download(
                Storage::disk('local')->path($receiptPath),
                'Ricevuta_' . $invoice->invoice_number . '.xml'
            );

        } catch (\Exception $e) {
            Log::error('Errore nel download della ricevuta', [
                'invoice_id' => $invoice->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nel download della ricevuta');
        }
    }

    /**
     * Aggiorna lo stato della fattura basandosi sui dati del Pool
     */
    private function updateInvoiceStatusFromPool(Invoice $invoice, array $poolData): void
    {
        // Implementazione della logica di parsing del pool
        // Questo dipenderà dalla struttura esatta dei dati FatturaPA

        // Esempio di logica semplificata
        $invoiceFound = false;
        $fatturapakeyToFind = $invoice->fatturapa_key;

        // Cerca la fattura nei dati del pool
        if (isset($poolData['documenti']) && is_array($poolData['documenti'])) {
            foreach ($poolData['documenti'] as $doc) {
                if (isset($doc['id']) && $doc['id'] === $fatturapakeyToFind) {
                    $invoiceFound = true;

                    // Aggiorna lo stato
                    $newStatus = 'accepted'; // Logica di mapping dello stato
                    $invoice->update([
                        'fatturapa_status' => $newStatus,
                        'fatturapa_accepted_at' => now(),
                    ]);

                    break;
                }
            }
        }

        if (!$invoiceFound) {
            Log::warning('Fattura non trovata nel pool di FatturaPA', [
                'invoice_id' => $invoice->id,
                'fatturapa_key' => $fatturapakeyToFind,
            ]);
        }
    }

    /**
     * Lista tutte le fatture con gestione FatturaPA
     */
    public function list(Request $request): RedirectResponse
    {
        $status = $request->get('status', null);
        $search = $request->get('search', null);

        $params = [];
        if (is_string($status) && trim($status) !== '') {
            $params['fatturapa'] = trim($status);
        } else {
            $params['fatturapa'] = 'sent_any';
        }
        if (is_string($search) && trim($search) !== '') {
            $params['search'] = trim($search);
        }

        return redirect()->route('invoices.index', $params);
    }

    /**
     * Lista fatture non ancora inviate a FatturaPA (coda invio)
     */
    public function toSend(Request $request): RedirectResponse
    {
        $search = $request->get('search', null);

        $params = ['fatturapa' => 'to_send'];
        if (is_string($search) && trim($search) !== '') {
            $params['search'] = trim($search);
        }

        return redirect()->route('invoices.index', $params);
    }

    /**
     * Mostra le notifiche ricevute
     */
    public function notifications(Request $request): RedirectResponse
    {
        $params = $request->only([
            'status',
            'search',
            'category',
            'per_page',
            'per_page_other',
        ]);

        $params = array_filter($params, fn ($v) => $v !== null && $v !== '');

        return redirect()->route('notifications.index', $params);
    }

    /**
     * Mostra il dettaglio di una notifica
     */
    public function notificationDetail(FatturapaNotification $notification): RedirectResponse
    {
        return redirect()->route('notifications.show', $notification);
    }

    public function markNotificationProcessed(FatturapaNotification $notification): RedirectResponse
    {
        $notification->markAsProcessed();

        return redirect()
            ->back()
            ->with('success', 'Notifica marcata come processata');
    }

    public function downloadNotificationStoredFile(FatturapaNotification $notification)
    {
        $path = (string) ($notification->file_path ?? '');
        if ($path === '' || !Storage::disk('local')->exists($path)) {
            return redirect()
                ->back()
                ->with('error', 'File non disponibile (scaricalo prima dal Pool)');
        }

        $downloadName = $notification->file_name ?: basename($path);
        $fullPath = Storage::disk('local')->path($path);

        return response()->download($fullPath, $downloadName);
    }

    /**
     * Scarica il file della notifica usando la URI del Pool e lo salva in storage.
     */
    public function fetchNotificationFileFromPool(FatturapaNotification $notification): RedirectResponse
    {
        $data = $notification->notification_data;
        $uri = is_array($data) ? ($data['URI'] ?? null) : null;

        if (!is_string($uri) || trim($uri) === '') {
            return redirect()
                ->back()
                ->with('error', 'URI non presente nella notifica');
        }

        $fileName = $notification->file_name
            ?: basename((string) (parse_url($uri, PHP_URL_PATH) ?: ''))
            ?: ('pool_' . $notification->id);

        $fileName = $this->sanitizePoolFileName($fileName);
        $path = \App\Services\TenantFatturapaStorage::path('pool', $fileName);

        try {
            if (!Storage::disk('local')->exists($path)) {
                $service = $this->service();
                $content = $service->downloadFile($uri);

                if (!is_string($content) || $content === '') {
                    return redirect()
                        ->back()
                        ->with('error', 'Download fallito (file vuoto o non disponibile)');
                }

                Storage::disk('local')->put($path, $content);
            }

            $updates = ['file_path' => $path];
            if (empty($notification->file_name)) {
                $updates['file_name'] = $fileName;
            }
            $notification->update($updates);

            return redirect()
                ->back()
                ->with('success', 'File scaricato e salvato: ' . $fileName);
        } catch (\Throwable $e) {
            Log::warning('Download file da Pool fallito', [
                'notification_id' => $notification->id,
                'fatturapa_notification_id' => $notification->fatturapa_notification_id,
                'uri' => $this->sanitizeNotificationDataForView(['URI' => $uri])['URI'] ?? '***',
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore download: ' . $e->getMessage());
        }
    }

    /**
     * Rimuove querystring/tokens da URL presenti nel payload (es. SAS in URI).
     */
    private function sanitizeNotificationDataForView(array $data): array
    {
        $sanitizeString = function (string $value): string {
            if (!str_starts_with($value, 'http://') && !str_starts_with($value, 'https://')) {
                return $value;
            }

            $parts = parse_url($value);
            if (!is_array($parts)) {
                return '***';
            }

            $scheme = $parts['scheme'] ?? 'https';
            $host = $parts['host'] ?? '***';
            $path = $parts['path'] ?? '';

            return $scheme . '://' . $host . $path . (isset($parts['query']) ? '?***' : '');
        };

        $walk = function ($value) use (&$walk, $sanitizeString) {
            if (is_array($value)) {
                $out = [];
                foreach ($value as $k => $v) {
                    $out[$k] = $walk($v);
                }
                return $out;
            }

            if (is_string($value)) {
                return $sanitizeString($value);
            }

            return $value;
        };

        return $walk($data);
    }

    private function sanitizePoolFileName(string $fileName): string
    {
        $fileName = trim($fileName);
        $fileName = str_replace(['\\', '/'], '_', $fileName);
        $fileName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $fileName) ?: 'file';

        return ltrim($fileName, '.');
    }
}
