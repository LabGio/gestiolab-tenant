<?php

namespace App\Services;

use App\Models\ReceivedInvoice;
use App\Models\FatturapaNotification;
use App\Models\Customer;
use SimpleXMLElement;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Exception;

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
        if ($this->fatturapaService) {
            return $this->fatturapaService;
        }

        $this->fatturapaService = new FatturapaService();
        return $this->fatturapaService;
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
            if (empty($existing->notification_id) && !empty($notification->fatturapa_notification_id)) {
                $existing->update(['notification_id' => $notification->fatturapa_notification_id]);
            }
            return $existing;
        }

        $localPath = (string) ($notification->file_path ?? '');
        if ($localPath === '') {
            $uri = $data['URI'] ?? null;
            if (!is_string($uri) || trim($uri) === '') {
                throw new Exception('File non presente e URI mancante nella notifica Pool.');
            }

            $fileName = $notification->file_name
                ?: basename((string) (parse_url($uri, PHP_URL_PATH) ?: ''))
                ?: ('pool_' . $notification->id);
            $fileName = $this->sanitizeFileName($fileName);

            $localPath = 'fatturapa/pool/' . $fileName;
            if (!Storage::disk('local')->exists($localPath)) {
                $content = $this->service()->downloadFile($uri);
                if (!is_string($content) || $content === '') {
                    throw new Exception('Download fallito (file vuoto o non disponibile).');
                }
                Storage::disk('local')->put($localPath, $content);
            }

            $notification->update([
                'file_path' => $localPath,
                'file_name' => $notification->file_name ?: basename($localPath),
            ]);
        }

        if (!Storage::disk('local')->exists($localPath)) {
            throw new Exception('File non trovato nello storage locale: ' . $localPath);
        }

        $absolute = Storage::disk('local')->path($localPath);
        $xmlContent = null;

        $lower = mb_strtolower($localPath);
        if (str_ends_with($lower, '.p7m') || str_ends_with($lower, '.xml.p7m')) {
            $xmlContent = $this->extractXmlFromP7mFile($absolute);
        } else {
            $xmlContent = file_get_contents($absolute);
        }

        if (!is_string($xmlContent) || trim($xmlContent) === '') {
            throw new Exception('Contenuto XML non disponibile dopo estrazione.');
        }

        // Store extracted XML under fatturapa/received/
        $baseName = (string) ($data['NomeFile'] ?? $data['Name'] ?? basename($localPath));
        $baseName = $this->sanitizeFileName($baseName);
        $baseName = preg_replace('/\.p7m$/i', '', $baseName) ?: $baseName;
        if (!str_ends_with(mb_strtolower($baseName), '.xml')) {
            $baseName .= '.xml';
        }

        $receivedPath = 'fatturapa/received/' . $baseName;
        Storage::disk('local')->put($receivedPath, $xmlContent);

        $invoice = $this->processReceivedInvoiceXml(
            $xmlContent,
            $receivedPath,
            $baseName,
            $key,
            true
        );

        if (!$invoice) {
            throw new Exception('Impossibile creare la fattura ricevuta dal file XML.');
        }

        if (!empty($notification->fatturapa_notification_id)) {
            $invoice->update(['notification_id' => $notification->fatturapa_notification_id]);
        }

        return $invoice;
    }

    private function extractXmlFromP7mFile(string $absolutePath): string
    {
        // We rely on openssl CLI. Extracts content without certificate validation.
        $outFile = tempnam(sys_get_temp_dir(), 'fp_xml_');
        if (!is_string($outFile) || $outFile === '') {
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

        $lastError = null;
        foreach ($candidates as $cmd) {
            $process = new Process($cmd);
            $process->setTimeout(30);
            $process->run();

            if ($process->isSuccessful() && file_exists($outFile) && filesize($outFile) > 0) {
                $xml = file_get_contents($outFile) ?: '';
                @unlink($outFile);
                return $this->normalizeXmlContent($xml);
            }

            $lastError = trim(($process->getErrorOutput() ?: $process->getOutput()) ?: 'openssl extraction failed');
        }

        @unlink($outFile);
        throw new Exception('Estrazione XML da .p7m fallita: ' . ($lastError ?: 'errore sconosciuto'));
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

            if (!$paalData) {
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
                        'document' => $doc,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return $downloaded;

        } catch (Exception $e) {
            Log::error('Errore nel download delle fatture ricevute', [
                'error' => $e->getMessage(),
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

            if (!$paalData) {
                $error = [
                    'type' => 'no_paal_data',
                    'message' => 'Nessun dato PAAL ricevuto da FatturaPA',
                    'source' => $paalResult['source'] ?? null,
                ];

                if (!empty($paalResult['error']) && is_array($paalResult['error'])) {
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

                        if (!$rowKey) {
                            $report['skipped_missing_key']++;
                            continue;
                        }

                        if ($fatturaaKey && ReceivedInvoice::where('fatturapa_key', $fatturaaKey)->exists()) {
                            $report['skipped_already_present']++;
                            continue;
                        }

                        $invoice = $this->downloadReceivedInvoiceOrFail($doc);
                        if (!$invoice) {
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
                            'message' => $e->getMessage(),
                            'document' => $doc,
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
                'error' => $e->getMessage(),
                'document' => $docData,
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
        $fatturaaKey = $docData['Id'] ?? $docData['InvoiceId'] ?? null;

        if (!$rowKey || $direzione !== 'ricezione') {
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

        if (!$downloadStartData || !isset($downloadStartData['Complete'])) {
            throw new Exception('Impossibile avviare il download da FatturaPA');
        }

        // Scarica il file XML
        $xmlContent = $this->service()->downloadFile($downloadStartData['Complete']);

        if (!$xmlContent) {
            throw new Exception('Errore durante il download del file');
        }

        // Salva il file
        $fileName = $downloadStartData['Name'] ?? 'fattura_' . time() . '.xml';
        $filePath = 'fatturapa/received/' . $fileName;
        Storage::disk('local')->put($filePath, $xmlContent);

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

            if (!$xml) {
                $first = $errors[0] ?? null;
                $details = $first ? (trim((string) $first->message) . ' (line ' . (int) $first->line . ')') : 'errore sconosciuto';
                throw new Exception('Impossibile parsare il file XML: ' . $details);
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

            // Cerca il cliente per VAT
            if (!empty($invoiceData['supplier_vat'])) {
                $customer = Customer::where('vat_number', $invoiceData['supplier_vat'])
                    ->orWhere('company_name', $invoiceData['supplier_name'])
                    ->first();
                $invoiceData['customer_id'] = $customer?->id;
            }

            // Crea il record
            $receivedInvoice = ReceivedInvoice::create($invoiceData);

            return $receivedInvoice;

        } catch (Exception $e) {
            Log::error('Errore nel processing del file XML', [
                'error' => $e->getMessage(),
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
            $supplierName = trim($nome . ' ' . $cognome);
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

        if (!is_string($data['invoice_date']) || trim($data['invoice_date']) === '') {
            throw new Exception('Data fattura mancante nel file XML (DatiGeneraliDocumento/Data).');
        }

        return $data;
    }

    private function xpathFirstText(SimpleXMLElement $xml, string $expression): ?string
    {
        $nodes = $xml->xpath($expression);
        if ($nodes === false || !isset($nodes[0])) {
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
        $pendingInvoices = ReceivedInvoice::where('status', 'received')->get();

        foreach ($pendingInvoices as $invoice) {
            try {
                // Esegui le operazioni di processing
                // Ad esempio: validazione, categorizzazione, ecc.

                $invoice->markAsProcessed();
                $processed++;

                Log::info('Fattura ricevuta processata', [
                    'invoice_id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                ]);

            } catch (Exception $e) {
                Log::error('Errore nel processing della fattura ricevuta', [
                    'invoice_id' => $invoice->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $processed;
    }

    /**
     * Archivia le fatture ricevute più vecchie di N giorni
     */
    public function archiveOldReceivedInvoices(int $daysOld = 90): int
    {
        $archived = 0;
        $cutoffDate = now()->subDays($daysOld);

        $invoices = ReceivedInvoice::where('status', 'processed')
            ->where('processed_at', '<', $cutoffDate)
            ->get();

        foreach ($invoices as $invoice) {
            try {
                $invoice->markAsArchived();
                $archived++;
            } catch (Exception $e) {
                Log::error('Errore nell\'archiviazione della fattura', [
                    'invoice_id' => $invoice->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $archived;
    }

    /**
     * Scarica il file XML di una fattura ricevuta
     */
    public function downloadXmlFile(ReceivedInvoice $invoice): string
    {
        if (!Storage::disk('local')->exists($invoice->xml_file_path)) {
            throw new Exception('File XML non trovato');
        }

        return Storage::disk('local')->get($invoice->xml_file_path);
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
                        'nome_attacco' => (string)$allegato->NomeAttacco ?? '',
                        'formato_attacco' => (string)$allegato->FormatoAttacco ?? '',
                        'descrizione_attacco' => (string)$allegato->DescrizioneAttacco ?? '',
                    ];
                }
            }

            return $attachments;

        } catch (Exception $e) {
            Log::error('Errore nell\'estrazione degli allegati', [
                'invoice_id' => $invoice->id,
                'error' => $e->getMessage(),
            ]);
            return [];
        }
    }
}
