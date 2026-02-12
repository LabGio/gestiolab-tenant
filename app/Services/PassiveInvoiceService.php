<?php

namespace App\Services;

use App\Models\ReceivedInvoice;
use App\Models\Customer;
use SimpleXMLElement;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Exception;

/**
 * Servizio per la gestione della fatturazione passiva
 * Scarica, processa e archivia le fatture ricevute tramite FatturaPA
 */
class PassiveInvoiceService
{
    private ?FatturapaService $fatturapaService;

    public function __construct(FatturapaService $fatturapaService = null)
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
        string $fatturaaKey
    ): ?ReceivedInvoice {
        try {
            $xml = simplexml_load_string($xmlContent);

            if (!$xml) {
                throw new Exception('Impossibile parsare il file XML');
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
            ]);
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

        // Namespace
        $ns = $xml->getNamespaces(true);

        try {
            // Dati della fattura
            if (isset($xml->FatturaBody->DatiFattura)) {
                $datiFattura = $xml->FatturaBody->DatiFattura;
                $data['invoice_number'] = (string)$datiFattura->NumeroFattura ?? '';
                $data['invoice_date'] = (string)$datiFattura->DataFattura ?? null;
            }

            // Dati del mittente (fornitore)
            if (isset($xml->FatturaBody->DatiMittente)) {
                $datiMittente = $xml->FatturaBody->DatiMittente;

                if (isset($datiMittente->DatiAnagraficiMittente->IdFiscaleIVA)) {
                    $data['supplier_vat'] = (string)$datiMittente->DatiAnagraficiMittente->IdFiscaleIVA->IdCodice;
                }

                if (isset($datiMittente->DatiAnagraficiMittente->Anagrafica)) {
                    $data['supplier_name'] = (string)$datiMittente->DatiAnagraficiMittente->Anagrafica->Denominazione ?? '';
                }

                if (isset($datiMittente->IndirizzMittente)) {
                    $indirizzo = $datiMittente->IndirizzMittente;
                    $data['supplier_address'] = trim(
                        (string)($indirizzo->Indirizzo ?? '') . ' ' .
                        (string)($indirizzo->CAP ?? '') . ' ' .
                        (string)($indirizzo->Comune ?? '')
                    );
                }
            }

            // Totali
            if (isset($xml->FatturaBody->DatiFattura->TotaliDocumento)) {
                $totali = $xml->FatturaBody->DatiFattura->TotaliDocumento;
                $data['subtotal'] = (float)($totali->Imponibile ?? 0);
                $data['vat_amount'] = (float)($totali->ImportoIVA ?? 0);
                $data['total'] = (float)($totali->ImportoTotale ?? 0);
            }

        } catch (Exception $e) {
            Log::warning('Errore nell\'estrazione dei dati XML', [
                'error' => $e->getMessage(),
            ]);
        }

        return $data;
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
