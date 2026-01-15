<?php

namespace App\Jobs;

use App\Models\FatturapaNotification;
use App\Models\Invoice;
use App\Services\FatturapaService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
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

    private FatturapaService $fatturapaService;

    /**
     * Create a new job instance.
     */
    public function __construct()
    {
        $this->fatturapaService = new FatturapaService();
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            Log::info('Inizio polling notifiche FatturaPA');

            // Verifica la connessione
            if (!$this->fatturapaService->verify()) {
                Log::warning('Impossibile verificare la connessione a FatturaPA');
                return;
            }

            // Recupera il pool di notifiche
            $poolData = $this->fatturapaService->getPool();

            if (!$poolData) {
                Log::warning('Nessun dato ricevuto dal Pool di FatturaPA');
                return;
            }

            // Elabora le notifiche
            $this->processNotifications($poolData);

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
    private function processNotifications(array $poolData): void
    {
        // La struttura esatta dipende da FatturaPA
        // Questo è un esempio di implementazione

        $events = $poolData['Events'] ?? $poolData['eventi'] ?? [];

        foreach ($events as $event) {
            try {
                $this->processEvent($event);
            } catch (Exception $e) {
                Log::error('Errore nell\'elaborazione di un evento', [
                    'error' => $e->getMessage(),
                    'event' => $event,
                ]);
            }
        }
    }

    /**
     * Elabora un singolo evento
     */
    private function processEvent(array $event): void
    {
        // Estrai i dati dell'evento
        $notificationId = $event['Id'] ?? $event['NotificationId'] ?? null;
        $type = $event['Type'] ?? $event['Tipo'] ?? 'unknown';
        $invoiceKey = $event['InvoiceKey'] ?? $event['Chiave'] ?? null;
        $status = $event['Status'] ?? $event['Stato'] ?? 'unknown';

        if (!$notificationId) {
            Log::warning('Notifica senza ID ricevuta dal Pool');
            return;
        }

        // Verifica se la notifica è già stata processata
        if (FatturapaNotification::where('fatturapa_notification_id', $notificationId)->exists()) {
            Log::debug('Notifica già processata', ['notification_id' => $notificationId]);
            return;
        }

        // Trova la fattura associata
        $invoice = null;
        if ($invoiceKey) {
            $invoice = Invoice::where('fatturapa_key', $invoiceKey)->first();
        }

        // Crea la notifica
        $notification = new FatturapaNotification([
            'invoice_id' => $invoice?->id,
            'notification_type' => $type,
            'fatturapa_notification_id' => $notificationId,
            'status' => 'pending',
            'notification_data' => $event,
            'description' => $this->describeEvent($type, $status),
            'received_at' => now(),
        ]);

        $notification->save();

        // Elabora l'evento
        $this->handleNotification($notification, $invoice);

        // Segna come processata
        $notification->markAsProcessed();

        Log::info('Notifica processata', [
            'notification_id' => $notificationId,
            'type' => $type,
            'invoice_id' => $invoice?->id,
        ]);
    }

    /**
     * Elabora una notifica specifica
     */
    private function handleNotification(FatturapaNotification $notification, ?Invoice $invoice): void
    {
        if (!$invoice) {
            return;
        }

        $type = $notification->notification_type;

        match ($type) {
            'Trasmissione', 'Transmission' => $this->handleTransmission($notification, $invoice),
            'Ricevimento', 'Receipt' => $this->handleReceipt($notification, $invoice),
            'Consegna', 'Delivery' => $this->handleDelivery($notification, $invoice),
            'Rifiuto', 'Reject' => $this->handleRejection($notification, $invoice),
            'Scarto', 'Discard' => $this->handleDiscard($notification, $invoice),
            default => null,
        };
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
            default => 'Evento: ' . $type . ' - Stato: ' . $status,
        };
    }
}
