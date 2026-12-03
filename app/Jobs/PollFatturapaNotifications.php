<?php

namespace App\Jobs;

use App\Models\FatturapaNotification;
use App\Models\Invoice;
use App\Models\CreditNote;
use App\Models\ReceivedInvoice;
use App\Models\TenantFatturapaSettings;
use App\Services\FatturapaService;
use App\Jobs\DownloadReceivedInvoices;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Exception;
use RuntimeException;
use Throwable;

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
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        try {
            Log::info('Inizio polling notifiche FatturaPA');

            // IMPORTANT: jobs are serialized; do not keep service instances as properties.
            $fatturapaService = new FatturapaService();

            // Verifica la connessione
            if (!$fatturapaService->verify()) {
                throw new RuntimeException('Impossibile verificare la connessione a FatturaPA.');
            }

            // Recupera il pool di notifiche
            $poolData = $fatturapaService->getPool();

            if ($poolData === null) {
                throw new RuntimeException('Impossibile recuperare il Pool FatturaPA.');
            }

            // Elabora le notifiche
            $result = $this->processNotifications($poolData);

            // Passive: if we saw new incoming documents and auto-download is enabled,
            // enqueue the PAAL-based download job (dedupe happens inside the service).
            $settings = TenantFatturapaSettings::current();
            if (($result['new_passive'] ?? 0) > 0
                && $settings->passive_enabled
                && $settings->passive_auto_download) {
                dispatch(new DownloadReceivedInvoices());
            }

            Log::info('Polling completato con successo');

        } catch (Throwable $e) {
            Log::error('Errore durante il polling delle notifiche', [
                'exception' => class_basename($e),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            throw $e;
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
                $created = DB::transaction(fn () => $this->processEvent($event));
                if ($created) {
                    $processed++;
                    if (($created['direction'] ?? null) === 'A') {
                        $newPassive++;
                    } elseif (($created['direction'] ?? null) === 'V') {
                        $newActive++;
                    }
                }
            } catch (Throwable $e) {
                Log::error('Errore nell\'elaborazione di un evento', [
                    'exception' => class_basename($e),
                ]);
                throw $e;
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

        // Prefer upstream direction field from Pool JSON (Direzione/Direction), fallback to RowKey.
        $poolDirection = $event['Direzione'] ?? $event['Direction'] ?? null;
        $direction = $this->normalizeDirection($poolDirection);
        if (!$direction && $rowKey) {
            $direction = $this->extractDirectionFromRowKey($rowKey);
        }

        // For outgoing invoices, our DB stores fatturapa_key = UploadStart.Name (hash)
        $fatturapaName = $event['Name'] ?? null;

        $status = $event['Status'] ?? $event['Stato'] ?? 'unknown';

        if (!$notificationId) {
            throw new RuntimeException('Notifica FatturaPA senza identificativo.');
        }

        // Verifica se la notifica è già stata processata
        if (FatturapaNotification::where('fatturapa_notification_id', $notificationId)->exists()) {
            Log::debug('Notifica già processata', ['notification_id' => $notificationId]);
            return null;
        }

        $kind = $this->classifyRowKind($rowKey, $event);

        // Try to keep upstream Tipo/Type if present, otherwise classify.
        $type = $event['Tipo'] ?? $event['Type'] ?? null;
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

        // Trova la nota di credito associata (stessa logica della fattura)
        $creditNote = null;
        if (!$invoice && !empty($fatturapaName)) {
            $creditNote = CreditNote::where('fatturapa_key', $fatturapaName)->first();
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
            'credit_note_id' => $creditNote?->id,
            'received_invoice_id' => $receivedInvoice?->id,
            'notification_type' => $type,
            'fatturapa_notification_id' => $notificationId,
            'status' => 'pending',
            'notification_data' => $event,
            'description' => $this->describeEvent($type, $status),
            'file_name' => $this->extractFileNameFromRowKey($rowKey),
            'received_at' => $this->extractTimestamp($event) ?? now(),
        ]);

        $notification->save();

        // Passive (Acquisto) MetaDati rows are not essential on their own: link them to the
        // corresponding Acquisto/Ricezione notification so UI can show them as details.
        $this->linkPurchaseReceiptAndMetadata($notification);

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
            'credit_note_id' => $creditNote?->id,
            'received_invoice_id' => $receivedInvoice?->id,
        ]);

        return ['direction' => $direction, 'kind' => $kind];
    }

    private function linkPurchaseReceiptAndMetadata(FatturapaNotification $notification): void
    {
        $data = is_array($notification->notification_data) ? $notification->notification_data : [];

        $dir = (string) ($data['Direzione'] ?? $data['Direction'] ?? '');
        $tipo = (string) ($data['Tipo'] ?? $data['Type'] ?? '');

        $isPurchase = mb_strtolower(trim($dir)) === 'acquisto';
        if (!$isPurchase) {
            return;
        }

        $tipoLower = mb_strtolower(trim($tipo));
        $isReceipt = $tipoLower === 'ricezione';
        $isMetadata = $tipoLower === 'metadati' || $tipo === 'MetaDati';

        if (!$isReceipt && !$isMetadata) {
            return;
        }

        [$sdi, $nomeFile] = $this->purchaseKeysFromPoolData($data, $notification);

        if (!$sdi && !$nomeFile) {
            return;
        }

        if ($isMetadata) {
            if (!empty($notification->parent_notification_id)) {
                return;
            }

            $receipt = $this->findPurchaseReceiptNotification($sdi, $nomeFile);
            if (!$receipt) {
                return;
            }

            $notification->update(['parent_notification_id' => $receipt->id]);

            // MetaDati are a detail row: once linked, mark processed to avoid pending noise.
            if (($notification->status ?? null) === 'pending') {
                $notification->markAsProcessed();
            }
            return;
        }

        // If we just stored a Ricezione, attach any prior MetaDati rows.
        if ($isReceipt) {
            $metas = $this->findPurchaseMetadataNotifications($sdi, $nomeFile);
            foreach ($metas as $meta) {
                if (empty($meta->parent_notification_id)) {
                    $meta->update(['parent_notification_id' => $notification->id]);
                }
                if (($meta->status ?? null) === 'pending') {
                    $meta->markAsProcessed();
                }
            }
        }
    }

    /**
     * @return array{0:?string,1:?string} [IdentificativoSdI, NomeFile]
     */
    private function purchaseKeysFromPoolData(array $data, FatturapaNotification $notification): array
    {
        $sdi = $data['IdentificativoSdI']
            ?? $data['IdentificativoSDI']
            ?? $data['identificativo_sdi']
            ?? null;

        $nomeFile = $data['NomeFile']
            ?? $data['nome_file']
            ?? $notification->file_name
            ?? null;

        $sdi = is_string($sdi) ? trim($sdi) : null;
        $nomeFile = is_string($nomeFile) ? trim($nomeFile) : null;

        if ($sdi === '') {
            $sdi = null;
        }
        if ($nomeFile === '') {
            $nomeFile = null;
        }

        return [$sdi, $nomeFile];
    }

    private function findPurchaseReceiptNotification(?string $sdi, ?string $nomeFile): ?FatturapaNotification
    {
        $q = FatturapaNotification::query()
            ->whereNull('parent_notification_id')
            ->where('notification_data->Direzione', 'Acquisto')
            ->where('notification_data->Tipo', 'Ricezione');

        if ($sdi) {
            $q->where(function ($w) use ($sdi) {
                $w->where('notification_data->IdentificativoSdI', $sdi)
                    ->orWhere('notification_data->IdentificativoSDI', $sdi);
            });
        } elseif ($nomeFile) {
            $q->where(function ($w) use ($nomeFile) {
                $w->where('notification_data->NomeFile', $nomeFile)
                    ->orWhere('file_name', $nomeFile);
            });
        }

        return $q->latest('received_at')->first();
    }

    /**
     * @return \Illuminate\Support\Collection<int, FatturapaNotification>
     */
    private function findPurchaseMetadataNotifications(?string $sdi, ?string $nomeFile)
    {
        $q = FatturapaNotification::query()
            ->whereNull('parent_notification_id')
            ->where('notification_data->Direzione', 'Acquisto')
            ->where(function ($w) {
                $w->where('notification_data->Tipo', 'MetaDati')
                    ->orWhere('notification_data->Tipo', 'Metadati')
                    ->orWhere('notification_type', 'Metadati')
                    ->orWhere('fatturapa_notification_id', 'like', '%_MT_%');
            });

        if ($sdi) {
            $q->where(function ($w) use ($sdi) {
                $w->where('notification_data->IdentificativoSdI', $sdi)
                    ->orWhere('notification_data->IdentificativoSDI', $sdi);
            });
        } elseif ($nomeFile) {
            $q->where(function ($w) use ($nomeFile) {
                $w->where('notification_data->NomeFile', $nomeFile)
                    ->orWhere('file_name', $nomeFile);
            });
        }

        return $q->get();
    }

    private function normalizeDirection(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $v = mb_strtolower(trim($value));
        if ($v === '') {
            return null;
        }

        // Pool JSON often uses business terms.
        if (in_array($v, ['acquisto', 'ricezione', 'passivo', 'a'], true)) {
            return 'A';
        }
        if (in_array($v, ['vendita', 'invio', 'attivo', 'v'], true)) {
            return 'V';
        }

        return null;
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
        $rawType = is_array($data)
            ? (string) (($data['Tipo'] ?? $data['Type'] ?? $notification->notification_type ?? ''))
            : (string) ($notification->notification_type ?? '');
        $descr = is_array($data) ? (string) ($data['Descrizione'] ?? '') : '';

        $typeLower = mb_strtolower($rawType);
        $descrLower = mb_strtolower($descr);

        if ($rowKey && str_contains($rowKey, '_RC_')) {
            $this->handleDelivery($notification, $invoice);
            return;
        }

        if ($this->isDiscardNotification($typeLower, $descrLower)) {
            $this->handleDiscard($notification, $invoice);
            return;
        }

        if ($this->isRejectionNotification($typeLower, $descrLower)) {
            $this->handleRejection($notification, $invoice);
            return;
        }

        if ($this->isAcceptanceNotification($typeLower, $descrLower)) {
            $this->handleReceipt($notification, $invoice);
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
        $errorMessage = $notification->notification_data['Descrizione']
            ?? $notification->notification_data['ErrorMessage']
            ?? 'La fattura è stata rifiutata';

        $invoice->update([
            'fatturapa_status' => 'rejected',
            'fatturapa_error_message' => $errorMessage,
            'fatturapa_error_details' => json_encode([
                'error_code' => $errorDetails,
                'rejected_at' => now(),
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
            'fatturapa_error_message' => $notification->notification_data['Descrizione']
                ?? $notification->notification_data['ErrorMessage']
                ?? 'La fattura è stata scartata',
        ]);

        Log::warning('Fattura scartata da FatturaPA', [
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
        ]);
    }

    private function isDiscardNotification(string $typeLower, string $descrLower): bool
    {
        return str_contains($typeLower, 'scarto')
            || str_contains($descrLower, 'scarto');
    }

    private function isRejectionNotification(string $typeLower, string $descrLower): bool
    {
        return str_contains($typeLower, 'rifiut')
            || str_contains($descrLower, 'rifiut');
    }

    private function isAcceptanceNotification(string $typeLower, string $descrLower): bool
    {
        if ($typeLower === '' && $descrLower === '') {
            return false;
        }

        if (str_contains($typeLower, 'scarto') || str_contains($typeLower, 'rifiut')) {
            return false;
        }

        if (str_contains($descrLower, 'scarto') || str_contains($descrLower, 'rifiut')) {
            return false;
        }

        return str_contains($typeLower, 'ricev')
            || str_contains($typeLower, 'receipt')
            || str_contains($typeLower, 'accett')
            || str_contains($descrLower, 'accett')
            || str_contains($descrLower, 'ricevut')
            || str_contains($descrLower, 'presa in carico');
    }

    /**
     * Genera una descrizione dell'evento
     */
    private function describeEvent(string $type, string $status): string
    {
        $typeTrim = trim($type);
        $typeLower = mb_strtolower($typeTrim);
        $suffix = $status !== 'unknown' ? (' - Stato: ' . $status) : '';

        // Synthetic categories produced by this job.
        if (in_array($typeTrim, ['active.receipt', 'active.metadata', 'active.document'], true)) {
            return match ($typeTrim) {
                'active.receipt' => 'Notifica/ricevuta documento (attivo)',
                'active.metadata' => 'Metadati documento (attivo)',
                'active.document' => 'Documento trasmesso (attivo)',
                default => 'Evento: ' . $typeTrim . $suffix,
            };
        }
        if (in_array($typeTrim, ['passive.receipt', 'passive.metadata', 'passive.document'], true)) {
            return match ($typeTrim) {
                'passive.receipt' => 'Notifica/ricevuta documento (passivo)',
                'passive.metadata' => 'Metadati documento (passivo)',
                'passive.document' => 'Documento ricevuto (passivo)',
                default => 'Evento: ' . $typeTrim . $suffix,
            };
        }

        // Exact known values (Pool can use Italian/English labels).
        if (in_array($typeTrim, ['Trasmissione', 'Transmission'], true)) {
            return 'Fattura trasmessa a FatturaPA';
        }
        if (in_array($typeTrim, ['Ricevimento', 'Receipt'], true)) {
            return 'Fattura accettata da FatturaPA';
        }
        if ($typeLower === 'ricezione') {
            return 'Documento ricevuto (Ricezione)';
        }
        if (in_array($typeTrim, ['Consegna', 'Delivery'], true)) {
            return 'Fattura consegnata al destinatario';
        }
        if (in_array($typeTrim, ['Rifiuto', 'Reject'], true)) {
            return 'Fattura rifiutata';
        }
        if (in_array($typeTrim, ['Scarto', 'Discard'], true)) {
            return 'Fattura scartata';
        }
        if (in_array($typeLower, ['metadati', 'metadati documento', 'metadati_doc', 'metadata'], true)
            || $typeTrim === 'MetaDati') {
            return 'Metadati documento';
        }

        // Heuristics for common real-world notification types (case-insensitive, partial match).
        // Examples: RicevutaConsegna, NotificaScarto, NotificaMancataConsegna, NotificaEsito,
        // DecorrenzaTermini, AttestazioneTrasmissioneFattura, etc.
        if (str_contains($typeLower, 'metad')) {
            return 'Metadati documento';
        }
        if (str_contains($typeLower, 'scarto')) {
            return 'Fattura scartata';
        }
        if (str_contains($typeLower, 'rifiut')) {
            return 'Fattura rifiutata';
        }
        if (str_contains($typeLower, 'accett')) {
            return 'Fattura accettata da FatturaPA';
        }
        if (str_contains($typeLower, 'decorrenza')) {
            return 'Decorrenza termini';
        }
        if (str_contains($typeLower, 'esito')) {
            return 'Notifica esito committente';
        }
        if (str_contains($typeLower, 'mancata') || str_contains($typeLower, 'impossibilita')) {
            if (str_contains($typeLower, 'consegna') || str_contains($typeLower, 'recapito')) {
                return 'Mancata consegna al destinatario';
            }
        }
        if (str_contains($typeLower, 'consegna')) {
            return 'Fattura consegnata al destinatario';
        }
        if (str_contains($typeLower, 'ricezione') || str_contains($typeLower, 'ricev')) {
            return 'Documento ricevuto (Ricezione)';
        }
        if (str_contains($typeLower, 'attestazione') || str_contains($typeLower, 'trasmissione')) {
            return 'Attestazione trasmissione a FatturaPA';
        }

        return 'Evento: ' . ($typeTrim !== '' ? $typeTrim : $type) . $suffix;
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
