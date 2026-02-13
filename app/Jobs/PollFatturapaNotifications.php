<?php

namespace App\Jobs;

use App\Models\FatturapaNotification;
use App\Models\Invoice;
use App\Models\ReceivedInvoice;
use App\Services\FatturapaService;
use App\Jobs\DownloadReceivedInvoices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Exception;

/**
 * Job per il polling del Pool di FatturaPA
 * Recupera le notifiche di stato delle fatture inviate
 */
class PollFatturapaNotifications implements ShouldQueue
{
    use Queueable;

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Log::info('Inizio polling notifiche FatturaPA');

            // IMPORTANT: jobs are serialized; do not keep service instances as properties.
            $fatturapaService = new FatturapaService();

            // Verifica la connessione
            if (!$fatturapaService->verify()) {
                Log::warning('Impossibile verificare la connessione a FatturaPA');
                return;
            }

            // Recupera il pool di notifiche
            $poolData = $fatturapaService->getPool();

            if (!$poolData) {
                Log::warning('Nessun dato ricevuto dal Pool di FatturaPA');
                return;
            }

            // Elabora le notifiche
            $result = $this->processNotifications($poolData);

            // Passive: if we saw new incoming documents and auto-download is enabled,
            // enqueue the PAAL-based download job (dedupe happens inside the service).
            if (($result['new_passive'] ?? 0) > 0
                && config('fatturapa.passive.enabled')
                && config('fatturapa.passive.auto_download')) {
                dispatch(new DownloadReceivedInvoices());
            }

            Log::info('Polling completato con successo');

        } catch (Exception $e) {
            Log::error('Errore durante il polling delle notifiche', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }
    }

    /**
     * Elabora le notifiche ricevute dal Pool
     */
    /**
     * @return array{processed:int,new_active:int,new_passive:int}
     */
    private function processNotifications(array $poolData): array
    {
        // Pool "Complete" payload is an Azure Table Storage OData response:
        // { "value": [ { PartitionKey, RowKey, Timestamp, Name, URI, Descrizione, ... }, ... ] }
        $events = [];

        if (isset($poolData['value']) && is_array($poolData['value'])) {
            $events = $poolData['value'];
        } elseif (isset($poolData['Events']) && is_array($poolData['Events'])) {
            $events = $poolData['Events'];
        } elseif (isset($poolData['eventi']) && is_array($poolData['eventi'])) {
            $events = $poolData['eventi'];
        }

        if (empty($events)) {
            Log::info('Pool FatturaPA: nessun evento da processare', [
                'keys' => array_keys($poolData),
            ]);
            return ['processed' => 0, 'new_active' => 0, 'new_passive' => 0];
        }

        $processed = 0;
        $newActive = 0;
        $newPassive = 0;

        foreach ($events as $event) {
            try {
                $created = $this->processEvent($event);
                if ($created) {
                    $processed++;
                    if (($created['direction'] ?? null) === 'A') {
                        $newPassive++;
                    } elseif (($created['direction'] ?? null) === 'V') {
                        $newActive++;
                    }
                }
            } catch (Exception $e) {
                Log::error('Errore nell\'elaborazione di un evento', [
                    'error' => $e->getMessage(),
                    'event' => $event,
                ]);
            }
        }

        return ['processed' => $processed, 'new_active' => $newActive, 'new_passive' => $newPassive];
    }

    /**
     * Elabora un singolo evento
     */
    /**
     * @return array{direction:?string,kind:?string}|null
     */
    private function processEvent(array $event): ?array
    {
        // Estrai i dati dell'evento
        $rowKey = $event['RowKey'] ?? null;
        $partitionKey = $event['PartitionKey'] ?? null;

        // For Azure Table rows, RowKey is the best unique identifier.
        $notificationId = $rowKey
            ?? ($event['Id'] ?? $event['NotificationId'] ?? null);

        $direction = $rowKey ? $this->extractDirectionFromRowKey($rowKey) : null;

        // For outgoing invoices, our DB stores fatturapa_key = UploadStart.Name (hash)
        $fatturapaName = $event['Name'] ?? null;

        $status = $event['Status'] ?? $event['Stato'] ?? 'unknown';

        if (!$notificationId) {
            Log::warning('Notifica senza ID ricevuta dal Pool');
            return null;
        }

        // Verifica se la notifica è già stata processata
        if (FatturapaNotification::where('fatturapa_notification_id', $notificationId)->exists()) {
            Log::debug('Notifica già processata', ['notification_id' => $notificationId]);
            return null;
        }

        $kind = $this->classifyRowKind($rowKey, $event);

        // Try to keep upstream Type/Tipo if present, otherwise classify.
        $type = $event['Type'] ?? $event['Tipo'] ?? null;
        if (!$type) {
            $type = match ($direction) {
                'V' => match ($kind) {
                    'receipt' => 'active.receipt',
                    'metadata' => 'active.metadata',
                    'xml', 'signed_xml' => 'active.document',
                    default => 'active.unknown',
                },
                'A' => match ($kind) {
                    'receipt' => 'passive.receipt',
                    'metadata' => 'passive.metadata',
                    'xml', 'signed_xml' => 'passive.document',
                    default => 'passive.unknown',
                },
                default => 'pool.unknown',
            };
        }

        // Trova la fattura associata
        $invoice = null;
        if (!empty($fatturapaName)) {
            $invoice = Invoice::where('fatturapa_key', $fatturapaName)->first();
        }

        // Passive: try to link to a received invoice
        $receivedInvoice = null;
        if ($direction === 'A') {
            $receivedInvoice = $this->findReceivedInvoiceForEvent($event, $rowKey);

            // Best-effort: if we linked it and it has no notification_id yet, store RowKey.
            if ($receivedInvoice && empty($receivedInvoice->notification_id) && $rowKey) {
                $receivedInvoice->update(['notification_id' => $rowKey]);
            }
        }

        // Crea la notifica
        $notification = new FatturapaNotification([
            'invoice_id' => $invoice?->id,
            'received_invoice_id' => $receivedInvoice?->id,
            'notification_type' => $type,
            'fatturapa_notification_id' => $notificationId,
            'status' => 'pending',
            'notification_data' => $event,
            'description' => $event['Descrizione'] ?? $this->describeEvent($type, $status),
            'file_name' => $this->extractFileNameFromRowKey($rowKey),
            'received_at' => $this->extractTimestamp($event) ?? now(),
        ]);

        $notification->save();

        // Elabora l'evento
        $this->handleNotification($notification, $invoice, $receivedInvoice, $direction, $kind);

        // Segna come processata.
        // Per il passivo, se non abbiamo ancora un aggancio alla ReceivedInvoice,
        // lasciamo pending così resta visibile/gestibile come backlog.
        if ($direction !== 'A' || $receivedInvoice) {
            $notification->markAsProcessed();
        }

        Log::info('Notifica processata', [
            'notification_id' => $notificationId,
            'type' => $type,
            'invoice_id' => $invoice?->id,
            'received_invoice_id' => $receivedInvoice?->id,
        ]);

        return ['direction' => $direction, 'kind' => $kind];
    }

    /**
     * Elabora una notifica specifica
     */
    private function handleNotification(
        FatturapaNotification $notification,
        ?Invoice $invoice,
        ?ReceivedInvoice $receivedInvoice,
        ?string $direction,
        ?string $kind,
    ): void
    {
        // Passive notifications: for now we only record them (linking is handled in processEvent).
        if ($direction === 'A') {
            return;
        }

        if (!$invoice) {
            return;
        }

        // Pool rows don't expose a consistent "Type" field; infer from RowKey/Descrizione.
        $data = $notification->notification_data ?? [];
        $rowKey = is_array($data) ? ($data['RowKey'] ?? null) : null;
        $descr = is_array($data) ? (string) ($data['Descrizione'] ?? '') : '';

        $descrLower = mb_strtolower($descr);

        if ($rowKey && str_contains($rowKey, '_RC_')) {
            $this->handleDelivery($notification, $invoice);
            return;
        }

        if ($descrLower !== '' && (str_contains($descrLower, 'scarto') || str_contains($descrLower, 'rifiut'))) {
            $this->handleRejection($notification, $invoice);
            return;
        }

        // Default fallback: treat as transmission progress for outgoing documents.
        $this->handleTransmission($notification, $invoice);
    }

    /**
     * Gestisce la notifica di trasmissione
     */
    private function handleTransmission(FatturapaNotification $notification, Invoice $invoice): void
    {
        // Aggiorna lo status della fattura
        $invoice->update([
            'fatturapa_status' => 'sent',
            'fatturapa_sent_at' => $notification->received_at,
        ]);

        Log::info('Fattura trasmessa a FatturaPA', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
        ]);
    }

    /**
     * Gestisce la notifica di ricevimento (accettazione)
     */
    private function handleReceipt(FatturapaNotification $notification, Invoice $invoice): void
    {
        $invoice->update([
            'fatturapa_status' => 'accepted',
            'fatturapa_accepted_at' => $notification->received_at,
        ]);

        Log::info('Fattura accettata da FatturaPA', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
        ]);
    }

    /**
     * Gestisce la notifica di consegna al cliente
     */
    private function handleDelivery(FatturapaNotification $notification, Invoice $invoice): void
    {
        $invoice->update([
            'fatturapa_status' => 'notified',
            'fatturapa_notified_at' => $notification->received_at,
        ]);

        Log::info('Fattura notificata al cliente', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
        ]);
    }

    /**
     * Gestisce la notifica di rifiuto
     */
    private function handleRejection(FatturapaNotification $notification, Invoice $invoice): void
    {
        $errorDetails = $notification->notification_data['ErrorCode'] ?? 'Unknown';
        $errorMessage = $notification->notification_data['ErrorMessage'] ?? 'La fattura è stata rifiutata';

        $invoice->update([
            'fatturapa_status' => 'rejected',
            'fatturapa_error_message' => $errorMessage,
            'fatturapa_error_details' => json_encode([
                'error_code' => $errorDetails,
                'rejected_at' => now(),
                'notification_data' => $notification->notification_data,
            ]),
        ]);

        Log::warning('Fattura rifiutata da FatturaPA', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
            'error_code' => $errorDetails,
        ]);
    }

    /**
     * Gestisce la notifica di scarto
     */
    private function handleDiscard(FatturapaNotification $notification, Invoice $invoice): void
    {
        $invoice->update([
            'fatturapa_status' => 'discarded',
            'fatturapa_error_message' => 'La fattura è stata scartata',
        ]);

        Log::warning('Fattura scartata da FatturaPA', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
        ]);
    }

    /**
     * Genera una descrizione dell'evento
     */
    private function describeEvent(string $type, string $status): string
    {
        return match ($type) {
            'Trasmissione', 'Transmission' => 'Fattura trasmessa a FatturaPA',
            'Ricevimento', 'Receipt' => 'Fattura accettata da FatturaPA',
            'Consegna', 'Delivery' => 'Fattura notificata al cliente',
            'Rifiuto', 'Reject' => 'Fattura rifiutata',
            'Scarto', 'Discard' => 'Fattura scartata',
            'active.receipt' => 'Notifica/ricevuta documento (attivo)',
            'active.metadata' => 'Metadati documento (attivo)',
            'active.document' => 'Documento trasmesso (attivo)',
            'passive.receipt' => 'Notifica/ricevuta documento (passivo)',
            'passive.metadata' => 'Metadati documento (passivo)',
            'passive.document' => 'Documento ricevuto (passivo)',
            default => 'Evento: ' . $type . ' - Stato: ' . $status,
        };
    }

    private function extractDirectionFromRowKey(string $rowKey): ?string
    {
        // Example: 20250508085451-V-IT01558670780_R0FA4.xml.p7m
        if (preg_match('/^\d{14}-([A-Z])-/u', $rowKey, $m)) {
            return $m[1];
        }

        return null;
    }

    private function extractFileNameFromRowKey(?string $rowKey): ?string
    {
        if (!$rowKey) {
            return null;
        }

        // After the second dash is typically the original filename.
        // 20250508085451-V-<filename>
        $parts = explode('-', $rowKey, 3);
        return $parts[2] ?? $rowKey;
    }

    private function classifyRowKind(?string $rowKey, array $event): ?string
    {
        $name = (string) ($event['Name'] ?? '');
        $candidate = $rowKey ?? $name;
        if ($candidate === '') {
            return null;
        }

        if (str_contains($candidate, '_RC_')) {
            return 'receipt';
        }

        if (str_contains($candidate, '_MT_')) {
            return 'metadata';
        }

        if (str_ends_with($candidate, '.xml.p7m') || str_ends_with($candidate, '.p7m')) {
            return 'signed_xml';
        }

        if (str_ends_with($candidate, '.xml')) {
            return 'xml';
        }

        return 'unknown';
    }

    private function findReceivedInvoiceForEvent(array $event, ?string $rowKey): ?ReceivedInvoice
    {
        // Best candidates for linking:
        // 1) received_invoices.notification_id == RowKey (if already stored)
        // 2) received_invoices.fatturapa_key == event.Name (if upstream uses same key)
        // 3) received_invoices.xml_file_name == filename from RowKey

        if ($rowKey) {
            $hit = ReceivedInvoice::where('notification_id', $rowKey)->first();
            if ($hit) {
                return $hit;
            }
        }

        $name = $event['Name'] ?? null;
        if (!empty($name)) {
            $hit = ReceivedInvoice::where('fatturapa_key', (string) $name)->first();
            if ($hit) {
                return $hit;
            }
        }

        $fileName = $this->extractFileNameFromRowKey($rowKey);
        if (!empty($fileName)) {
            return ReceivedInvoice::where('xml_file_name', (string) $fileName)->first();
        }

        return null;
    }

    private function extractTimestamp(array $event): ?Carbon
    {
        $ts = $event['Timestamp'] ?? $event['timestamp'] ?? null;
        if (!$ts) {
            return null;
        }

        try {
            return Carbon::parse((string) $ts);
        } catch (Exception) {
            return null;
        }
    }
}
