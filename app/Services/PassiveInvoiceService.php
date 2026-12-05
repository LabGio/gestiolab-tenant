<?php

namespace App\Services;

use App\Models\CodiceIva;
use App\Models\FatturapaNotification;
use App\Models\Product;
use App\Models\ReceivedInvoice;
use App\Models\ReceivedInvoiceLine;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\Accounting\AccountingService;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use SimpleXMLElement;
use Symfony\Component\Process\Process;

/**
 * Servizio per la gestione della fatturazione passiva
 * Scarica, processa e archivia le fatture ricevute tramite FatturaPA
 */
class PassiveInvoiceService
{
    private ?FatturapaService $fatturapaService;

    public function __construct(?FatturapaService $fatturapaService = null)
    {
        $this->fatturapaService = $fatturapaService;
    }

    private function service(): FatturapaService
    {
        return $this->fatturapaService ?? new FatturapaService();
    }

    /**
     * Importa/crea una ReceivedInvoice partendo da una notifica Pool (bypass PAAL).
     *
     * Flusso:
     * - usa file_path se presente, altrimenti scarica da URI
     * - se file è .p7m, estrae XML con openssl
     * - crea ReceivedInvoice tramite processReceivedInvoiceXml()
     * - NON marca notifiche come processed: lo fa il controller.
     */
    public function importReceivedInvoiceFromPoolNotification(FatturapaNotification $notification): ReceivedInvoice
    {
        $data = is_array($notification->notification_data) ? $notification->notification_data : [];
        $direzione = (string) ($data['Direzione'] ?? $data['Direction'] ?? '');
        $tipo = (string) ($data['Tipo'] ?? $data['Type'] ?? '');

        // Guardrails: questa importazione ha senso solo per acquisti/ricezione.
        if ($direzione !== 'Acquisto' || $tipo !== 'Ricezione') {
            throw new Exception('Notifica non importabile: Direzione/Tipo non compatibili (serve Acquisto/Ricezione).');
        }

        // Determine a stable unique key for received_invoices.fatturapa_key.
        $key = (string) ($data['IdentificativoSdI'] ?? $data['Id'] ?? $data['InvoiceId'] ?? $data['Name'] ?? $notification->fatturapa_notification_id ?? '');
        $key = trim($key);
        if ($key === '') {
            throw new Exception('Chiave univoca mancante nel payload Pool (IdentificativoSdI/Name).');
        }

        $existing = ReceivedInvoice::where('fatturapa_key', $key)->first();
        if ($existing) {
            // Best-effort link.
            if (empty($existing->notification_id) && ! empty($notification->fatturapa_notification_id)) {
                $existing->update(['notification_id' => $notification->fatturapa_notification_id]);
            }

            return $existing;
        }

        $localPath = (string) ($notification->file_path ?? '');
        if ($localPath === '') {
            $uri = $data['URI'] ?? null;
            if (! is_string($uri) || trim($uri) === '') {
                throw new Exception('File non presente e URI mancante nella notifica Pool.');
            }

            $fileName = $notification->file_name
                ?: basename((string) (parse_url($uri, PHP_URL_PATH) ?: ''))
                ?: ('pool_'.$notification->id);
            $fileName = $this->sanitizeFileName($fileName);

            $localPath = TenantFatturapaStorage::documentPath('pool', $fileName, $notification);
            if (! Storage::disk('local')->exists($localPath)) {
                $content = $this->service()->downloadFile($uri);
                if (! is_string($content) || $content === '') {
                    throw new Exception('Download fallito (file vuoto o non disponibile).');
                }
                if (!Storage::disk('local')->put($localPath, $content)) {
                    throw new \RuntimeException('Impossibile salvare il file della notifica.');
                }
            }

            $notification->update([
                'file_path' => $localPath,
                'file_name' => $notification->file_name ?: basename($localPath),
            ]);
        }

        TenantFatturapaStorage::assertDocumentPath($localPath, 'pool', $notification);
        if (! Storage::disk('local')->exists($localPath)) {
            throw new Exception('File non trovato nello storage locale: '.$localPath);
        }

        $absolute = Storage::disk('local')->path($localPath);
        $xmlContent = null;

        $lower = mb_strtolower($localPath);
        if (str_ends_with($lower, '.p7m') || str_ends_with($lower, '.xml.p7m')) {
            $xmlContent = $this->extractXmlFromP7mFile($absolute);
        } else {
            $xmlContent = file_get_contents($absolute);
        }

        if (! is_string($xmlContent) || trim($xmlContent) === '') {
            throw new Exception('Contenuto XML non disponibile dopo estrazione.');
        }

        // Store extracted XML under fatturapa/received/
        $baseName = (string) ($data['NomeFile'] ?? $data['Name'] ?? basename($localPath));
        $baseName = $this->sanitizeFileName($baseName);
        $baseName = preg_replace('/\.p7m$/i', '', $baseName) ?: $baseName;
        if (! str_ends_with(mb_strtolower($baseName), '.xml')) {
            $baseName .= '.xml';
        }

        $receivedPath = TenantFatturapaStorage::receivedPath($baseName, $key);
        if (!Storage::disk('local')->put($receivedPath, $xmlContent)) {
            throw new \RuntimeException('Impossibile salvare il file XML della fattura ricevuta.');
        }

        $invoice = $this->processReceivedInvoiceXml(
            $xmlContent,
            $receivedPath,
            $baseName,
            $key,
            true
        );

        if (! $invoice) {
            throw new Exception('Impossibile creare la fattura ricevuta dal file XML.');
        }

        if (! empty($notification->fatturapa_notification_id)) {
            $invoice->update(['notification_id' => $notification->fatturapa_notification_id]);
        }

        return $invoice;
    }

    private function extractXmlFromP7mFile(string $absolutePath): string
    {
        // We rely on openssl CLI. Extracts content without certificate validation.
        $outFile = tempnam(sys_get_temp_dir(), 'fp_xml_');
        if (! is_string($outFile) || $outFile === '') {
            throw new Exception('Impossibile creare file temporaneo per estrazione XML.');
        }

        $candidates = [
            // Most common for FatturaPA .p7m: DER CMS SignedData
            ['openssl', 'cms', '-verify', '-noverify', '-inform', 'DER', '-in', $absolutePath, '-out', $outFile],
            // Fallback: some setups accept DER via smime
            ['openssl', 'smime', '-verify', '-noverify', '-inform', 'DER', '-in', $absolutePath, '-out', $outFile],
            // Last resort
            ['openssl', 'smime', '-verify', '-noverify', '-in', $absolutePath, '-out', $outFile],
        ];

        try {
            $lastError = null;
            foreach ($candidates as $cmd) {
                $process = new Process($cmd);
                $process->setTimeout(30);
                $process->run();

                if ($process->isSuccessful() && file_exists($outFile) && filesize($outFile) > 0) {
                    $xml = file_get_contents($outFile) ?: '';

                    return $this->normalizeXmlContent($xml);
                }

                $lastError = trim(($process->getErrorOutput() ?: $process->getOutput()) ?: 'openssl extraction failed');
            }

            throw new Exception('Estrazione XML da .p7m fallita: '.($lastError ?: 'errore sconosciuto'));
        } finally {
            if ((file_exists($outFile) || is_link($outFile)) && !unlink($outFile)) {
                throw new \RuntimeException('Impossibile eliminare il file temporaneo XML.');
            }
        }
    }

    private function normalizeXmlContent(string $content): string
    {
        // Remove BOM / leading junk; ensure XML starts from first '<'
        $content = ltrim($content, "\xEF\xBB\xBF\x00\x1A\x0D\x0A\x20\t");

        $pos = strpos($content, '<');
        if ($pos === false) {
            return $content;
        }

        return $pos > 0 ? substr($content, $pos) : $content;
    }

    private function sanitizeFileName(string $fileName): string
    {
        $fileName = trim($fileName);
        $fileName = str_replace(['\\', '/'], '_', $fileName);
        $fileName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $fileName) ?: 'file';

        return ltrim($fileName, '.');
    }

    /**
     * Scarica tutte le fatture ricevute da FatturaPA
     */
    public function downloadAllReceivedInvoices(): array
    {
        try {
            // Ottiene la lista dei documenti ricevuti
            $paalData = $this->service()->getPaal();

            if (! $paalData) {
                Log::warning('Nessun dato PAAL ricevuto da FatturaPA');

                return [];
            }

            $downloaded = [];
            $documents = $paalData['documenti'] ?? $paalData['documents'] ?? [];

            foreach ($documents as $doc) {
                try {
                    // Filtra solo i documenti ricevuti (direzione 'ricezione')
                    if (($doc['Direzione'] ?? $doc['Direction'] ?? '') !== 'ricezione') {
                        continue;
                    }

                    $result = $this->downloadReceivedInvoice($doc);
                    if ($result) {
                        $downloaded[] = $result;
                    }
                } catch (Exception $e) {
                    Log::error('Errore nel download di una fattura ricevuta', [
                        'exception' => class_basename($e),
                    ]);
                }
            }

            return $downloaded;

        } catch (Exception $e) {
            Log::error('Errore nel download delle fatture ricevute', [
                'exception' => class_basename($e),
            ]);

            return [];
        }
    }

    /**
     * Scarica tutte le fatture ricevute producendo un report strutturato.
     * Utile per logging dettagliato (e invio via mail) senza dover parsare log testuali.
     */
    public function downloadAllReceivedInvoicesReport(): array
    {
        $startedAt = now();

        $report = [
            'started_at' => $startedAt->toIso8601String(),
            'ended_at' => null,
            'paal_source' => null,
            'paal_cache_stored_at' => null,
            'documents_total' => 0,
            'documents_ricezione' => 0,
            'downloaded_count' => 0,
            'downloaded' => [],
            'skipped_wrong_direction' => 0,
            'skipped_missing_key' => 0,
            'skipped_already_present' => 0,
            'skipped_unknown' => 0,
            'errors_count' => 0,
            'errors' => [],
        ];

        try {
            $paalResult = $this->service()->getPaalDetailed();
            $paalData = $paalResult['data'] ?? null;

            $report['paal_source'] = $paalResult['source'] ?? null;
            $report['paal_cache_stored_at'] = $paalResult['cache_stored_at'] ?? null;

            if (! $paalData) {
                $error = [
                    'type' => 'no_paal_data',
                    'message' => 'Nessun dato PAAL ricevuto da FatturaPA',
                    'source' => $paalResult['source'] ?? null,
                ];

                if (! empty($paalResult['error']) && is_array($paalResult['error'])) {
                    $error = array_merge($error, $paalResult['error']);
                }

                $report['errors'][] = $error;
            } else {
                $documents = $paalData['documenti'] ?? $paalData['documents'] ?? [];
                $report['documents_total'] = is_countable($documents) ? count($documents) : 0;

                foreach ($documents as $doc) {
                    try {
                        $direction = ($doc['Direzione'] ?? $doc['Direction'] ?? '');
                        if ($direction !== 'ricezione') {
                            $report['skipped_wrong_direction']++;

                            continue;
                        }

                        $report['documents_ricezione']++;

                        $rowKey = $doc['Key'] ?? $doc['RowKey'] ?? null;
                        $fatturaaKey = $doc['Id'] ?? $doc['InvoiceId'] ?? null;

                        if (! $rowKey) {
                            $report['skipped_missing_key']++;

                            continue;
                        }

                        if ($fatturaaKey && ReceivedInvoice::where('fatturapa_key', $fatturaaKey)->exists()) {
                            $report['skipped_already_present']++;

                            continue;
                        }

                        $invoice = $this->downloadReceivedInvoiceOrFail($doc);
                        if (! $invoice) {
                            $report['skipped_unknown']++;

                            continue;
                        }

                        $report['downloaded_count']++;
                        $report['downloaded'][] = [
                            'id' => $invoice->id,
                            'invoice_number' => $invoice->invoice_number,
                            'supplier_name' => $invoice->supplier_name,
                            'supplier_vat' => $invoice->supplier_vat,
                            'total' => $invoice->total,
                            'fatturapa_key' => $fatturaaKey,
                        ];
                    } catch (\Throwable $e) {
                        $report['errors'][] = [
                            'type' => 'download_error',
                            'message' => 'Errore durante il download del documento.',
                            'exception' => class_basename($e),
                        ];
                    }
                }
            }
        } finally {
            $report['ended_at'] = now()->toIso8601String();
            $report['errors_count'] = count($report['errors']);
        }

        return $report;
    }

    /**
     * Scarica una singola fattura ricevuta
     */
    public function downloadReceivedInvoice(array $docData): ?ReceivedInvoice
    {
        try {
            return $this->downloadReceivedInvoiceOrFail($docData);
        } catch (\Throwable $e) {
            Log::error('Errore nel download della fattura ricevuta', [
                'exception' => class_basename($e),
            ]);

            return null;
        }
    }

    /**
     * Variante che lancia eccezioni per consentire la raccolta dettagliata degli errori.
     */
    private function downloadReceivedInvoiceOrFail(array $docData): ?ReceivedInvoice
    {
        $direzione = $docData['Direzione'] ?? $docData['Direction'] ?? '';
        $rowKey = $docData['Key'] ?? $docData['RowKey'] ?? null;
        $fatturaaKey = ($docData['Id'] ?? $docData['InvoiceId'] ?? null) ?: $rowKey;

        if (! $rowKey || $direzione !== 'ricezione') {
            return null;
        }

        // Verifica se già scaricata
        if ($fatturaaKey && ReceivedInvoice::where('fatturapa_key', $fatturaaKey)->exists()) {
            Log::debug('Fattura ricevuta già presente nel sistema', [
                'fatturapa_key' => $fatturaaKey,
            ]);

            return null;
        }

        // Avvia il download
        $downloadStartData = $this->service()->downloadStart($direzione, $rowKey);

        if (! $downloadStartData || ! isset($downloadStartData['Complete'])) {
            throw new Exception('Impossibile avviare il download da FatturaPA');
        }

        // Scarica il file XML
        $xmlContent = $this->service()->downloadFile($downloadStartData['Complete']);

        if (! $xmlContent) {
            throw new Exception('Errore durante il download del file');
        }

        // Salva il file
        $fileName = $this->sanitizeFileName($downloadStartData['Name'] ?? 'fattura_'.time().'.xml');
        $filePath = TenantFatturapaStorage::receivedPath($fileName, (string) $fatturaaKey);
        if (!Storage::disk('local')->put($filePath, $xmlContent)) {
            throw new \RuntimeException('Impossibile salvare il file XML della fattura ricevuta.');
        }

        // Processa il file XML
        $receivedInvoice = $this->processReceivedInvoiceXml(
            $xmlContent,
            $filePath,
            $fileName,
            (string) $fatturaaKey
        );

        Log::info('Fattura ricevuta scaricata e processata', [
            'fatturapa_key' => $fatturaaKey,
            'invoice_id' => $receivedInvoice?->id,
        ]);

        return $receivedInvoice;
    }

    /**
     * Processa il file XML della fattura ricevuta
     */
    public function processReceivedInvoiceXml(
        string $xmlContent,
        string $filePath,
        string $fileName,
        string $fatturaaKey,
        bool $throwOnError = false
    ): ?ReceivedInvoice {
        try {
            $xmlContent = $this->normalizeXmlContent($xmlContent);

            $prev = libxml_use_internal_errors(true);
            libxml_clear_errors();
            $xml = simplexml_load_string($xmlContent);
            $errors = libxml_get_errors();
            libxml_clear_errors();
            libxml_use_internal_errors($prev);

            if (! $xml) {
                $first = $errors[0] ?? null;
                $details = $first ? (trim((string) $first->message).' (line '.(int) $first->line.')') : 'errore sconosciuto';
                throw new Exception('Impossibile parsare il file XML: '.$details);
            }

            // Estrai i dati dalla fattura
            $invoiceData = $this->extractInvoiceData($xml);
            $invoiceData['fatturapa_key'] = $fatturaaKey;
            $invoiceData['xml_file_path'] = $filePath;
            $invoiceData['xml_file_name'] = $fileName;
            $invoiceData['received_at'] = now();
            $invoiceData['downloaded_at'] = now();
            $invoiceData['status'] = 'received';
            $invoiceData['xml_metadata'] = json_encode([
                'file_name' => $fileName,
                'fatturapa_key' => $fatturaaKey,
                'downloaded_at' => now()->toIso8601String(),
            ]);

            // Risolvi/crea il fornitore e collega supplier_id (modulo fornitori)
            $supplierVat = trim((string) ($invoiceData['supplier_vat'] ?? ''));
            $supplierName = trim((string) ($invoiceData['supplier_name'] ?? ''));
            $supplierAddress = trim((string) ($invoiceData['supplier_address'] ?? ''));

            if ($supplierName !== '') {
                $supplier = null;

                if ($supplierVat !== '') {
                    $supplier = Supplier::withTrashed()->where('vat_number', $supplierVat)->first();
                    if ($supplier && $supplier->trashed()) {
                        $supplier->restore();
                    }

                    if (! $supplier) {
                        $supplier = Supplier::create([
                            'company_name' => $supplierName,
                            'vat_number' => $supplierVat,
                            'address' => $supplierAddress !== '' ? $supplierAddress : null,
                            'payment_terms' => 30,
                            'status' => 'ACTIVE',
                        ]);
                    }
                } else {
                    // Fallback: senza P.IVA proviamo a non duplicare per nome.
                    $supplier = Supplier::withTrashed()
                        ->whereNull('vat_number')
                        ->where('company_name', $supplierName)
                        ->first();

                    if ($supplier && $supplier->trashed()) {
                        $supplier->restore();
                    }

                    if (! $supplier) {
                        $supplier = Supplier::create([
                            'company_name' => $supplierName,
                            'vat_number' => null,
                            'address' => $supplierAddress !== '' ? $supplierAddress : null,
                            'payment_terms' => 30,
                            'status' => 'ACTIVE',
                        ]);
                    }
                }

                $invoiceData['supplier_id'] = $supplier->id;
            }

            // Crea il record
            $receivedInvoice = ReceivedInvoice::create($invoiceData);

            // Sync righe (DettaglioLinee) in modalità ibrida: aggiorna sempre i dati base,
            // ma aggiorna classificazioni solo se la riga è in auto.
            try {
                $this->syncReceivedInvoiceLinesFromXml($receivedInvoice, $xml);
                $receivedInvoice->refreshProcessingStatus();
            } catch (\Throwable $e) {
                Log::warning('Sync righe fattura passiva fallito', [
                    'received_invoice_id' => $receivedInvoice->id,
                    'error' => class_basename($e),
                ]);
            }

            // Hook contabile: alla ricezione fattura passiva registriamo la prima nota.
            // - In semplificata: solo prima nota + scadenza
            // - In ordinaria: prima nota + partita doppia automatica
            if (app(\App\Services\TenantFeatures::class)->enabled('accounting')) {
                try {
                    (new AccountingService)->registerPrimaNotaFromReceivedInvoice($receivedInvoice);
                } catch (\Throwable $e) {
                    // Non blocchiamo il flusso di import: la contabilità può essere attivata/affinata dopo.
                    Log::warning('Registrazione contabile automatica fallita', [
                        'received_invoice_id' => $receivedInvoice->id,
                        'error' => class_basename($e),
                    ]);
                }
            }

            return $receivedInvoice;

        } catch (Exception $e) {
            Log::error('Errore nel processing del file XML', [
                'error' => class_basename($e),
                'file_name' => $fileName,
                'file_path' => $filePath,
                'fatturapa_key' => $fatturaaKey,
            ]);

            if ($throwOnError) {
                throw $e;
            }

            return null;
        }
    }

    /**
     * Estrae i dati dalla fattura XML
     */
    private function extractInvoiceData(SimpleXMLElement $xml): array
    {
        $data = [
            'invoice_number' => '',
            'invoice_date' => null,
            'supplier_vat' => '',
            'supplier_name' => '',
            'supplier_address' => '',
            'subtotal' => 0,
            'vat_amount' => 0,
            'total' => 0,
        ];

        // Tracciato standard FatturaPA (FatturaElettronica) - XPath senza namespace.
        $data['invoice_number'] = (string) ($this->xpathFirstText($xml, "//*[local-name()='DatiGeneraliDocumento']/*[local-name()='Numero']")
            ?? $this->xpathFirstText($xml, "//*[local-name()='DatiFattura']/*[local-name()='NumeroFattura']")
            ?? '');

        $data['invoice_date'] = (string) ($this->xpathFirstText($xml, "//*[local-name()='DatiGeneraliDocumento']/*[local-name()='Data']")
            ?? $this->xpathFirstText($xml, "//*[local-name()='DatiFattura']/*[local-name()='DataFattura']")
            ?? '');

        $data['supplier_vat'] = (string) ($this->xpathFirstText($xml, "//*[local-name()='CedentePrestatore']//*[local-name()='IdFiscaleIVA']/*[local-name()='IdCodice']")
            ?? $this->xpathFirstText($xml, "//*[local-name()='DatiMittente']//*[local-name()='IdFiscaleIVA']/*[local-name()='IdCodice']")
            ?? '');

        $supplierName = (string) ($this->xpathFirstText($xml, "//*[local-name()='CedentePrestatore']//*[local-name()='Anagrafica']/*[local-name()='Denominazione']")
            ?? $this->xpathFirstText($xml, "//*[local-name()='DatiMittente']//*[local-name()='Anagrafica']/*[local-name()='Denominazione']")
            ?? '');

        if ($supplierName === '') {
            $nome = (string) ($this->xpathFirstText($xml, "//*[local-name()='CedentePrestatore']//*[local-name()='Anagrafica']/*[local-name()='Nome']") ?? '');
            $cognome = (string) ($this->xpathFirstText($xml, "//*[local-name()='CedentePrestatore']//*[local-name()='Anagrafica']/*[local-name()='Cognome']") ?? '');
            $supplierName = trim($nome.' '.$cognome);
        }
        $data['supplier_name'] = $supplierName;

        $indirizzo = (string) ($this->xpathFirstText($xml, "//*[local-name()='CedentePrestatore']//*[local-name()='Sede']/*[local-name()='Indirizzo']")
            ?? $this->xpathFirstText($xml, "//*[local-name()='DatiMittente']//*[local-name()='Sede']/*[local-name()='Indirizzo']")
            ?? '');
        $cap = (string) ($this->xpathFirstText($xml, "//*[local-name()='CedentePrestatore']//*[local-name()='Sede']/*[local-name()='CAP']") ?? '');
        $comune = (string) ($this->xpathFirstText($xml, "//*[local-name()='CedentePrestatore']//*[local-name()='Sede']/*[local-name()='Comune']") ?? '');
        $prov = (string) ($this->xpathFirstText($xml, "//*[local-name()='CedentePrestatore']//*[local-name()='Sede']/*[local-name()='Provincia']") ?? '');
        $data['supplier_address'] = trim(implode(' ', array_filter([$indirizzo, $cap, $comune, $prov])));

        $totalDoc = $this->xpathFirstText($xml, "//*[local-name()='DatiGeneraliDocumento']/*[local-name()='ImportoTotaleDocumento']");
        if (is_string($totalDoc) && $totalDoc !== '') {
            $data['total'] = (float) $totalDoc;
        }

        $imponibili = $xml->xpath("//*[local-name()='DatiRiepilogo']/*[local-name()='ImponibileImporto']") ?: [];
        $imposte = $xml->xpath("//*[local-name()='DatiRiepilogo']/*[local-name()='Imposta']") ?: [];

        $subtotal = 0.0;
        foreach ($imponibili as $node) {
            $subtotal += (float) ((string) $node);
        }
        $vatAmount = 0.0;
        foreach ($imposte as $node) {
            $vatAmount += (float) ((string) $node);
        }

        if ($subtotal > 0) {
            $data['subtotal'] = $subtotal;
        }
        if ($vatAmount > 0) {
            $data['vat_amount'] = $vatAmount;
        }
        if ($data['total'] <= 0 && ($subtotal > 0 || $vatAmount > 0)) {
            $data['total'] = $subtotal + $vatAmount;
        }

        if (! is_string($data['invoice_date']) || trim($data['invoice_date']) === '') {
            throw new Exception('Data fattura mancante nel file XML (DatiGeneraliDocumento/Data).');
        }

        return $data;
    }

    /**
     * Best-effort: estrae un riassunto (fornitore/numero/totale) da un contenuto XML già scaricato.
     *
     * Nota: se il contenuto non è XML puro (es. .p7m binario), ritorna null.
     *
     * @return array{supplier_name:string,invoice_number:string,total:float}|null
     */
    public function extractInvoiceSummaryFromXmlContent(string $content): ?array
    {
        $xmlString = $this->tryExtractXmlString($content);
        if (! $xmlString) {
            return null;
        }

        $prev = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($xmlString);
            if (! $xml instanceof SimpleXMLElement) {
                return null;
            }

            $data = $this->extractInvoiceData($xml);

            return [
                'supplier_name' => (string) ($data['supplier_name'] ?? ''),
                'invoice_number' => (string) ($data['invoice_number'] ?? ''),
                'total' => (float) ($data['total'] ?? 0),
            ];
        } catch (\Throwable) {
            return null;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    private function tryExtractXmlString(string $content): ?string
    {
        $content = trim($content);
        if ($content === '') {
            return null;
        }

        // Fast-path: looks like XML already.
        if (str_starts_with($content, '<?xml') || str_starts_with($content, '<')) {
            return $content;
        }

        // Some sources may prepend garbage; try to find an XML prolog or root.
        $pos = strpos($content, '<?xml');
        if ($pos === false) {
            $pos = strpos($content, '<FatturaElettronica');
        }
        if ($pos === false) {
            $pos = strpos($content, '<p:FatturaElettronica');
        }

        if ($pos === false) {
            return null;
        }

        return substr($content, $pos);
    }

    /**
     * Estrae le righe DettaglioLinee (DatiBeniServizi) in formato normalizzato.
     */
    private function extractInvoiceLines(SimpleXMLElement $xml): array
    {
        $lines = [];

        $nodes = $xml->xpath("//*[local-name()='DatiBeniServizi']/*[local-name()='DettaglioLinee']") ?: [];
        foreach ($nodes as $node) {
            $lineNo = $this->xpathFirstText($node, "./*[local-name()='NumeroLinea']");
            $descrizione = $this->xpathFirstText($node, "./*[local-name()='Descrizione']");
            $quantita = $this->xpathFirstText($node, "./*[local-name()='Quantita']");
            $unita = $this->xpathFirstText($node, "./*[local-name()='UnitaMisura']");
            $prezzoUnit = $this->xpathFirstText($node, "./*[local-name()='PrezzoUnitario']");
            $prezzoTot = $this->xpathFirstText($node, "./*[local-name()='PrezzoTotale']");
            $aliquota = $this->xpathFirstText($node, "./*[local-name()='AliquotaIVA']");
            $natura = $this->xpathFirstText($node, "./*[local-name()='Natura']");

            // Codice articolo (prendiamo il primo se presente)
            $codeType = $this->xpathFirstText($node, "./*[local-name()='CodiceArticolo'][1]/*[local-name()='CodiceTipo']");
            $codeVal = $this->xpathFirstText($node, "./*[local-name()='CodiceArticolo'][1]/*[local-name()='CodiceValore']");

            // Codici articolo (tutti)
            $codiciArticolo = [];
            $codeNodes = $node->xpath("./*[local-name()='CodiceArticolo']") ?: [];
            foreach ($codeNodes as $cn) {
                $t = $this->xpathFirstText($cn, "./*[local-name()='CodiceTipo']");
                $v = $this->xpathFirstText($cn, "./*[local-name()='CodiceValore']");
                if ((string) $t !== '' || (string) $v !== '') {
                    $codiciArticolo[] = [
                        'tipo' => $t,
                        'valore' => $v,
                    ];
                }
            }

            // Altri dati gestionali (tutti)
            $altriDatiGestionali = [];
            $agdNodes = $node->xpath("./*[local-name()='AltriDatiGestionali']") ?: [];
            foreach ($agdNodes as $an) {
                $tipoDato = $this->xpathFirstText($an, "./*[local-name()='TipoDato']");
                $rifTesto = $this->xpathFirstText($an, "./*[local-name()='RiferimentoTesto']");
                $rifNumero = $this->xpathFirstText($an, "./*[local-name()='RiferimentoNumero']");
                $rifData = $this->xpathFirstText($an, "./*[local-name()='RiferimentoData']");

                if ((string) $tipoDato !== '' || (string) $rifTesto !== '' || (string) $rifNumero !== '' || (string) $rifData !== '') {
                    $altriDatiGestionali[] = [
                        'tipo_dato' => $tipoDato,
                        'riferimento_testo' => $rifTesto,
                        'riferimento_numero' => $rifNumero,
                        'riferimento_data' => $rifData,
                    ];
                }
            }

            $row = [
                'line_no' => is_string($lineNo) && $lineNo !== '' ? (int) $lineNo : null,
                'descrizione' => $descrizione,
                'quantita' => is_string($quantita) && $quantita !== '' ? (float) $quantita : null,
                'unita_misura' => $unita,
                'prezzo_unitario' => is_string($prezzoUnit) && $prezzoUnit !== '' ? (float) $prezzoUnit : null,
                // in FatturaPA spesso è imponibile linea (netto IVA)
                'imponibile' => is_string($prezzoTot) && $prezzoTot !== ''
                    ? (float) $prezzoTot
                    : (
                        (is_string($quantita) && $quantita !== '' && is_string($prezzoUnit) && $prezzoUnit !== '')
                            ? ((float) $quantita) * ((float) $prezzoUnit)
                            : 0.0
                    ),
                'aliquota_iva' => is_string($aliquota) && $aliquota !== '' ? (float) $aliquota : null,
                'natura_iva' => $natura,
                'product_code_type' => $codeType,
                'product_code' => $codeVal,
                'meta' => [
                    'codici_articolo' => $codiciArticolo,
                    'altri_dati_gestionali' => $altriDatiGestionali,
                    'raw' => [
                        'NumeroLinea' => $lineNo,
                        'Descrizione' => $descrizione,
                        'Quantita' => $quantita,
                        'UnitaMisura' => $unita,
                        'PrezzoUnitario' => $prezzoUnit,
                        'PrezzoTotale' => $prezzoTot,
                        'AliquotaIVA' => $aliquota,
                        'Natura' => $natura,
                        'CodiceTipo' => $codeType,
                        'CodiceValore' => $codeVal,
                    ],
                ],
            ];

            // Stable hash per invoice
            $row['source_hash'] = sha1(json_encode([
                $row['line_no'],
                (string) ($row['descrizione'] ?? ''),
                (string) ($row['quantita'] ?? ''),
                (string) ($row['prezzo_unitario'] ?? ''),
                (string) ($row['imponibile'] ?? ''),
                (string) ($row['aliquota_iva'] ?? ''),
                (string) ($row['natura_iva'] ?? ''),
                (string) ($row['product_code_type'] ?? ''),
                (string) ($row['product_code'] ?? ''),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            // Escludi righe a imponibile zero dalla gestione.
            // Usiamo tolleranza per evitare problemi di floating.
            if (abs((float) ($row['imponibile'] ?? 0.0)) < 0.00001) {
                continue;
            }

            $lines[] = $row;
        }

        return $lines;
    }

    /**
     * Upsert delle righe: aggiorna i dati base sempre; aggiorna classificazioni solo in modalità auto.
     */
    public function syncReceivedInvoiceLinesFromXml(ReceivedInvoice $invoice, SimpleXMLElement $xml): void
    {
        $rows = $this->extractInvoiceLines($xml);

        DB::transaction(function () use ($invoice, $rows) {
            // Pulizia: rimuove eventuali righe già salvate con imponibile=0.
            // Serve sia per storico, sia perché ora le escludiamo dall'import.
            ReceivedInvoiceLine::query()
                ->where('received_invoice_id', $invoice->id)
                ->where('imponibile', 0)
                ->delete();

            if (empty($rows)) {
                return;
            }

            foreach ($rows as $row) {
                /** @var ReceivedInvoiceLine $line */
                $line = ReceivedInvoiceLine::query()->firstOrNew([
                    'received_invoice_id' => $invoice->id,
                    'source_hash' => $row['source_hash'],
                ]);

                // Base fields always updated
                $line->fill([
                    'line_no' => $row['line_no'],
                    'descrizione' => $row['descrizione'],
                    'quantita' => $row['quantita'],
                    'unita_misura' => $row['unita_misura'],
                    'prezzo_unitario' => $row['prezzo_unitario'],
                    'imponibile' => $row['imponibile'],
                    'aliquota_iva' => $row['aliquota_iva'],
                    'natura_iva' => $row['natura_iva'],
                    'product_code_type' => $row['product_code_type'],
                    'product_code' => $row['product_code'],
                    'meta' => $row['meta'],
                ]);

                // New lines default to auto
                if (! $line->exists) {
                    $line->accounting_mode = 'auto';
                    $line->inventory_mode = 'auto';
                }

                $line->save();

                // Auto classification
                $this->autoClassifyLine($invoice, $line);
            }
        });
    }

    private function autoClassifyLine(ReceivedInvoice $invoice, ReceivedInvoiceLine $line): void
    {
        // ACCOUNTING auto: set conto_id default if missing
        if ($line->accounting_mode === 'auto' && app(\App\Services\TenantFeatures::class)->enabled('accounting')) {
            try {
                $company = \App\Models\CompanySetting::active();
                $piano = \App\Models\PianoDeiConti::defaultFor($company);
                $svc = new AccountingService;
                $contoCosto = $svc->getOrCreateSystemAccount($piano, 'purchases_expense');
                if (! $line->conto_id) {
                    $line->conto_id = $contoCosto->id;
                }

                if (! $line->codice_iva_id) {
                    $line->loadMissing('conto');
                    $line->codice_iva_id = $line->conto?->default_codice_iva_id;
                }

                if (! $line->codice_iva_id) {
                    $nature = trim((string) ($line->natura_iva ?? ''));
                    $rate = round((float) ($line->aliquota_iva ?? 0), 2);
                    $vatCode = CodiceIva::query()
                        ->where('is_active', true)
                        ->whereIn('scope', [CodiceIva::SCOPE_PURCHASE, CodiceIva::SCOPE_BOTH])
                        ->where('rate', $rate)
                        ->when($nature !== '', function ($query) use ($nature) {
                            $query->where(function ($builder) use ($nature) {
                                $builder->where('nature', $nature)
                                    ->orWhereNull('nature');
                            });
                        }, function ($query) {
                            $query->whereNull('nature');
                        })
                        ->orderByRaw('CASE WHEN nature IS NULL THEN 1 ELSE 0 END')
                        ->first();

                    $line->codice_iva_id = $vatCode?->id;
                }

                $line->save();
            } catch (\Throwable $e) {
                // ignore
            }
        }

        // INVENTORY auto: try match product by code and enable movement if integer qty
        if ($line->inventory_mode === 'auto') {
            $changed = false;
            $meta = is_array($line->meta) ? $line->meta : [];

            if (! $line->product_id) {
                $code = trim((string) ($line->product_code ?? ''));
                if ($code !== '') {
                    $product = Product::query()->where('sku', $code)->first();
                    if (! $product) {
                        $product = Product::query()->where('barcode', $code)->first();
                    }
                    if ($product) {
                        $line->product_id = $product->id;
                        $meta['product_match'] = [
                            'source' => 'code',
                            'matched_at' => now()->toIso8601String(),
                        ];
                        $changed = true;
                    }
                }
            }

            // Fallback: supplier-specific alias matching based on line description
            if (! $line->product_id && $invoice->supplier_id && is_string($line->descrizione) && trim($line->descrizione) !== '') {
                try {
                    $svc = app(ProductMatchingService::class);
                    $match = $svc->matchReceivedInvoiceLine($invoice, $line);
                    if ($match->matched && $match->productId) {
                        $line->product_id = $match->productId;
                        $meta['product_match'] = [
                            'source' => 'description',
                            'strategy' => $match->strategy,
                            'confidence' => $match->confidence,
                            'explanation' => $match->explanation,
                            'matched_at' => now()->toIso8601String(),
                        ];
                        $changed = true;
                    }
                } catch (\Throwable $e) {
                    // ignore: never block sync on matching errors
                }
            }

            $qty = $line->quantita !== null ? round((float) $line->quantita, 3) : null;
            if ($qty !== null && $qty > 0) {
                $line->inventory_qty = $qty;
                // Auto-enable only if product matched
                $line->inventory_enabled = (bool) $line->product_id;
                $changed = true;
            } else {
                $line->inventory_qty = null;
                $line->inventory_enabled = false;
                $changed = true;
            }

            if ($changed) {
                $line->meta = $meta;
                $line->save();
            }
        }
    }

    /**
     * Applica i movimenti di magazzino (carico) per le righe abilitate.
     * I movimenti sono idempotenti: una riga genera al massimo un movimento.
     */
    public function applyInventoryMovementsForReceivedInvoice(ReceivedInvoice $invoice): array
    {
        $lines = $invoice->lines()
            ->where('inventory_enabled', true)
            ->where('imponibile', '<>', 0)
            ->get();

        $created = 0;
        $skipped = 0;

        DB::transaction(function () use ($invoice, $lines, &$created, &$skipped) {
            foreach ($lines as $line) {
                if (! $line->product_id || ! $line->inventory_qty || $line->inventory_qty <= 0) {
                    $skipped++;

                    continue;
                }

                // unique constraint on received_invoice_line_id prevents duplicates
                if (StockMovement::query()->where('received_invoice_line_id', $line->id)->exists()) {
                    $skipped++;

                    continue;
                }

                $product = Product::lockForUpdate()->find($line->product_id);
                if (! $product) {
                    $skipped++;

                    continue;
                }

                StockMovement::create([
                    'product_id' => $product->id,
                    'received_invoice_id' => $invoice->id,
                    'received_invoice_line_id' => $line->id,
                    'direction' => 'in',
                    'quantity' => round((float) $line->inventory_qty, 3),
                    'reason' => 'received_invoice',
                    'meta' => [
                        'fatturapa_key' => $invoice->fatturapa_key,
                        'invoice_number' => $invoice->invoice_number,
                    ],
                ]);

                $product->stock = round((float) $product->stock + (float) $line->inventory_qty, 3);
                $product->tracks_stock = true;
                $product->save();

                $created++;
            }
        });

        return [
            'created' => $created,
            'skipped' => $skipped,
        ];
    }

    public function reopenReceivedInvoice(ReceivedInvoice $invoice): array
    {
        $analysis = $this->analyzeReopenReceivedInvoice($invoice);
        if (! empty($analysis['blockers'])) {
            throw new Exception((string) ($analysis['blockers'][0] ?? 'Storno non consentito.'));
        }

        $movements = $analysis['movements'];

        return DB::transaction(function () use ($invoice, $movements, $analysis): array {
            $revertedMovements = 0;

            foreach ($movements as $movement) {
                $product = $movement->product;
                if ($product) {
                    $product->stock = round((float) $product->stock - (float) $movement->quantity, 3);
                    $product->save();
                }

                $movement->delete();
                $revertedMovements++;
            }

            $deletedPaymentLinks = 0;
            $payments = $invoice->pagamenti()->with('scadenze')->get();
            foreach ($payments as $payment) {
                $deletedPaymentLinks += $payment->scadenze()->count();
                $payment->scadenze()->detach();
                $payment->delete();
            }

            $deletedPaymentPrimaNote = 0;
            $paymentPrimaNote = $invoice->primaNote()
                ->where('tipo', 'pagamento_fornitore')
                ->get();

            foreach ($paymentPrimaNote as $primaNota) {
                $primaNota->movimenti()->delete();
                $primaNota->delete();
                $deletedPaymentPrimaNote++;
            }

            $deletedPrimaNote = 0;
            $primaNote = $invoice->primaNote()
                ->whereIn('tipo', ['ricezione_fattura_passiva', 'system_fix_scadenza'])
                ->get();

            foreach ($primaNote as $primaNota) {
                $primaNota->movimenti()->delete();
                $primaNota->delete();
                $deletedPrimaNote++;
            }

            $deletedScadenze = $invoice->scadenze()->count();
            $invoice->scadenze()->delete();

            $resetLines = $invoice->lines()->update([
                'product_id' => null,
                'conto_id' => null,
                'codice_iva_id' => null,
                'accounting_mode' => 'auto',
                'inventory_enabled' => false,
                'inventory_mode' => 'auto',
                'inventory_qty' => null,
            ]);

            $invoice->markAsReceived();

            return [
                'reverted_movements' => $revertedMovements,
                'deleted_payments' => $analysis['payments_count'] ?? 0,
                'deleted_payment_links' => $deletedPaymentLinks,
                'deleted_payment_prima_nota' => $deletedPaymentPrimaNote,
                'deleted_prima_nota' => $deletedPrimaNote,
                'deleted_scadenze' => $deletedScadenze,
                'reset_lines' => $resetLines,
            ];
        });
    }

    public function analyzeReopenReceivedInvoice(ReceivedInvoice $invoice): array
    {
        $invoice->loadMissing([
            'lines',
            'pagamenti.scadenze',
            'scadenze',
            'primaNote.movimenti',
            'serials',
        ]);

        $movements = StockMovement::query()
            ->with('product')
            ->where('received_invoice_id', $invoice->id)
            ->get();

        $blockers = [];

        if (! $invoice->canBeReopened()) {
            $blockers[] = 'La fattura non e in uno stato riapribile.';
        }

        if ($invoice->serials->isNotEmpty()) {
            $blockers[] = 'Sono presenti numeri di serie collegati alla fattura.';
        }

        foreach ($movements as $movement) {
            $product = $movement->product;
            if (! $product) {
                continue;
            }

            if ((float) $product->stock < (float) $movement->quantity) {
                $label = trim((string) ($product->name ?? 'prodotto ID '.$movement->product_id));
                $blockers[] = 'Giacenza insufficiente per annullare il carico di '.$label.'.';
            }
        }

        return [
            'can_reopen' => empty($blockers),
            'blockers' => array_values(array_unique($blockers)),
            'movements' => $movements,
            'movements_count' => $movements->count(),
            'payments_count' => $invoice->pagamenti->count(),
            'payments_total' => round((float) $invoice->pagamenti->sum('importo'), 2),
            'payment_prima_note_count' => $invoice->primaNote->where('tipo', 'pagamento_fornitore')->count(),
            'serials_count' => $invoice->serials->count(),
        ];
    }

    private function xpathFirstText(SimpleXMLElement $xml, string $expression): ?string
    {
        $nodes = $xml->xpath($expression);
        if ($nodes === false || ! isset($nodes[0])) {
            return null;
        }

        $value = trim((string) $nodes[0]);

        return $value !== '' ? $value : null;
    }

    /**
     * Elabora tutte le fatture ricevute in sospeso
     */
    public function processPendingReceivedInvoices(): int
    {
        $processed = 0;
        $failed = 0;
        $pendingInvoices = ReceivedInvoice::whereIn('status', [
            ReceivedInvoice::STATUS_RECEIVED,
            ReceivedInvoice::STATUS_PARTIALLY_PROCESSED,
        ])->get();

        foreach ($pendingInvoices as $invoice) {
            try {
                $this->applyInventoryMovementsForReceivedInvoice($invoice);

                $invoice->refreshProcessingStatus();
                if ($invoice->status === ReceivedInvoice::STATUS_PROCESSED) {
                    $processed++;
                }

                Log::info('Fattura ricevuta processata', [
                    'invoice_id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                ]);

            } catch (\Throwable $e) {
                $failed++;
                Log::error('Errore nel processing della fattura ricevuta', [
                    'invoice_id' => $invoice->id,
                    'exception' => class_basename($e),
                ]);
            }
        }

        if ($failed > 0) {
            throw new \RuntimeException('Elaborazione fatture passive incompleta: '.$failed.' fatture non elaborate.');
        }

        return $processed;
    }

    /**
     * Archivia le fatture ricevute più vecchie di N giorni
     */
    public function archiveOldReceivedInvoices(int $daysOld = 90): int
    {
        $archived = 0;
        $failed = 0;
        $cutoffDate = now()->subDays($daysOld);

        $invoices = ReceivedInvoice::where('status', 'processed')
            ->where('processed_at', '<', $cutoffDate)
            ->get();

        foreach ($invoices as $invoice) {
            try {
                $archived += DB::transaction(function () use ($invoice, $cutoffDate): int {
                    $current = ReceivedInvoice::whereKey($invoice->id)
                        ->where('status', ReceivedInvoice::STATUS_PROCESSED)
                        ->where('processed_at', '<', $cutoffDate)
                        ->lockForUpdate()->first();
                    if (!$current) {
                        return 0;
                    }

                    $current->markAsArchived();
                    return 1;
                });
            } catch (\Throwable $e) {
                $failed++;
                Log::error('Errore nell\'archiviazione della fattura', [
                    'invoice_id' => $invoice->id,
                    'exception' => class_basename($e),
                ]);
            }
        }

        if ($failed > 0) {
            throw new \RuntimeException('Archiviazione fatture passive incompleta: '.$failed.' fatture non archiviate.');
        }

        return $archived;
    }

    /**
     * Scarica il file XML di una fattura ricevuta
     */
    public function downloadXmlFile(ReceivedInvoice $invoice): string
    {
        TenantFatturapaStorage::assertReceivedPath((string) $invoice->xml_file_path, $invoice);
        if (! Storage::disk('local')->exists($invoice->xml_file_path)) {
            throw new Exception('File XML non trovato');
        }

        return Storage::disk('local')->get($invoice->xml_file_path);
    }

    /**
     * Ricarica l'XML dal file salvato e sincronizza le righe DettaglioLinee.
     */
    public function syncLinesFromStoredXml(ReceivedInvoice $invoice): void
    {
        $xmlContent = $this->downloadXmlFile($invoice);
        $xmlContent = $this->normalizeXmlContent($xmlContent);

        $prev = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $xml = simplexml_load_string($xmlContent);
        $errors = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (! $xml) {
            $first = $errors[0] ?? null;
            $details = $first ? (trim((string) $first->message).' (line '.(int) $first->line.')') : 'errore sconosciuto';
            throw new Exception('Impossibile parsare il file XML: '.$details);
        }

        $this->syncReceivedInvoiceLinesFromXml($invoice, $xml);
    }

    /**
     * Estrae gli allegati dal file XML
     */
    public function extractAttachments(ReceivedInvoice $invoice): array
    {
        try {
            $xmlContent = $this->downloadXmlFile($invoice);
            $xml = simplexml_load_string($xmlContent);

            $attachments = [];

            // La struttura degli allegati dipende dall'XML
            // Questo è un esempio
            if (isset($xml->FatturaBody->Allegati)) {
                foreach ($xml->FatturaBody->Allegati as $allegato) {
                    $attachments[] = [
                        'nome_attacco' => (string) $allegato->NomeAttacco ?? '',
                        'formato_attacco' => (string) $allegato->FormatoAttacco ?? '',
                        'descrizione_attacco' => (string) $allegato->DescrizioneAttacco ?? '',
                    ];
                }
            }

            return $attachments;

        } catch (Exception $e) {
            Log::error('Errore nell\'estrazione degli allegati', [
                'invoice_id' => $invoice->id,
                'error' => class_basename($e),
            ]);

            return [];
        }
    }
}
