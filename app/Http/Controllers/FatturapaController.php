<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\FatturapaNotification;
use App\Services\FatturapaService;
use App\Services\FatturaXmlGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class FatturapaController extends Controller
{
    private ?FatturapaService $fatturapaService = null;

    public function __construct()
    {
        $this->middleware('auth');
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
     * Mostra il dashboard FatturaPA
     */
    public function dashboard(): View
    {
        $stats = [
            'draft' => Invoice::byFatturapaStatus('draft')->count(),
            'sent' => Invoice::byFatturapaStatus('sent')->count(),
            'accepted' => Invoice::byFatturapaStatus('accepted')->count(),
            'rejected' => Invoice::byFatturapaStatus('rejected')->count(),
            'pending_notifications' => FatturapaNotification::pending()->count(),
        ];

        $recentInvoices = Invoice::sentToFatturapa()
            ->latest('fatturapa_sent_at')
            ->limit(10)
            ->with('customer')
            ->get();

        $pendingNotifications = FatturapaNotification::pending()
            ->latest('received_at')
            ->limit(5)
            ->with('invoice')
            ->get();

        return view('fatturapa.dashboard', compact('stats', 'recentInvoices', 'pendingNotifications'));
    }

    /**
     * Mostra il form di invio per una fattura
     */
    public function sendForm(Invoice $invoice): View|RedirectResponse
    {
        if (!(bool) config('features.fatturapa_send')) {
            return redirect()
                ->route('invoices.show', $invoice)
                ->with('warning', 'Invio a FatturaPA disabilitato in configurazione.');
        }

        // Verifica che la fattura non sia già stata inviata
        if ($invoice->isSentToFatturapa()) {
            return redirect()
                ->route('fatturapa.show', $invoice)
                ->with('warning', 'Questa fattura è già stata inviata a FatturaPA');
        }

        return view('fatturapa.send', compact('invoice'));
    }

    /**
     * Invia la fattura a FatturaPA
     */
    public function send(Request $request, Invoice $invoice): RedirectResponse
    {
        if (!(bool) config('features.fatturapa_send')) {
            return redirect()
                ->route('invoices.show', $invoice)
                ->with('warning', 'Invio a FatturaPA disabilitato in configurazione.');
        }

        try {
            $service = $this->service();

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
            $xmlPath = 'fatturapa/invoices/' . $fileName;
            Storage::disk('local')->put($xmlPath, $xmlContent);

            // Completa l'upload
            if (!$service->uploadStop($uploadStartData['Name'] ?? $fileName)) {
                throw new \Exception('Errore nel completamento dell\'upload');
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
                ->route('fatturapa.show', $invoice)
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
    public function show(Invoice $invoice): View
    {
        $notifications = $invoice->fatturapaNotifications()
            ->latest('received_at')
            ->get();

        $poolData = null;
        if ($invoice->isSentToFatturapa()) {
            try {
                $poolData = $this->service()->getPaal();
            } catch (\Exception $e) {
                Log::warning('Impossibile recuperare i dati Pool FatturaPA', [
                    'invoice_id' => $invoice->id,
                    'error' => $e->getMessage(),
                ]);
                $poolData = null;
            }
        }

        return view('fatturapa.show', compact('invoice', 'notifications', 'poolData'));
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
            $poolData = $service->getPaal();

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
            $receiptPath = 'fatturapa/receipts/Ricevuta_' . $invoice->invoice_number . '.xml';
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
    public function list(Request $request): View
    {
        $perPage = $request->get('per_page', 15);
        $status = $request->get('status', null);
        $search = $request->get('search', null);

        $query = Invoice::sentToFatturapa()->with('customer');

        if ($status) {
            $query->byFatturapaStatus($status);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('customer', function ($qc) use ($search) {
                      $qc->where('company_name', 'like', "%{$search}%");
                  });
            });
        }

        $invoices = $query->latest('fatturapa_sent_at')->paginate($perPage);

        return view('fatturapa.list', compact('invoices', 'status'));
    }

    /**
     * Lista fatture non ancora inviate a FatturaPA (coda invio)
     */
    public function toSend(Request $request): View
    {
        $perPage = (int) $request->get('per_page', 15);
        $search = $request->get('search', null);
        $invoiceStatus = $request->get('invoice_status', null);

        $query = Invoice::query()->whereNull('fatturapa_key')->with('customer');

        if ($invoiceStatus) {
            $query->where('status', $invoiceStatus);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', function ($qc) use ($search) {
                        $qc->where('company_name', 'like', "%{$search}%");
                    });
            });
        }

        $invoices = $query->latest('invoice_date')->paginate($perPage);

        return view('fatturapa.to-send', compact('invoices', 'invoiceStatus', 'search'));
    }

    /**
     * Mostra le notifiche ricevute
     */
    public function notifications(Request $request): View
    {
        $status = $request->get('status', null);
        $type = $request->get('type', null);

        $query = FatturapaNotification::with('invoice');

        if ($status) {
            $query->where('status', $status);
        }

        if ($type) {
            $query->byType($type);
        }

        $notifications = $query->latest('received_at')->paginate(20);

        return view('fatturapa.notifications', compact('notifications', 'status', 'type'));
    }

    /**
     * Mostra il dettaglio di una notifica
     */
    public function notificationDetail(FatturapaNotification $notification): View
    {
        return view('fatturapa.notification-detail', compact('notification'));
    }
}
