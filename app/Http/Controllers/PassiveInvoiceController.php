<?php

namespace App\Http\Controllers;

use App\Jobs\PollFatturapaNotifications;
use App\Jobs\DownloadPoolNotificationFiles;
use App\Models\ReceivedInvoice;
use App\Models\FatturapaNotification;
use App\Models\Customer;
use App\Models\Product;
use App\Services\PassiveInvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use App\Mail\PassiveInvoicesDownloadAllReportMail;
use App\Services\FatturapaService;

class PassiveInvoiceController extends Controller
{
    private PassiveInvoiceService $service;

    public function __construct()
    {
        $this->middleware('auth');
        $this->service = new PassiveInvoiceService();
    }

    /**
     * Mostra il dashboard della fatturazione passiva
     */
    public function dashboard(): View
    {
        $stats = [
            'received' => ReceivedInvoice::where('status', 'received')->count(),
            'processed' => ReceivedInvoice::where('status', 'processed')->count(),
            'archived' => ReceivedInvoice::where('status', 'archived')->count(),
            'total_amount' => ReceivedInvoice::sum('total'),
            'pool_passive_pending' => FatturapaNotification::pending()
                ->where(function ($q) {
                    // Preferred: Pool JSON keys
                    $q->where(function ($qq) {
                        $qq->where('notification_data->Direzione', 'Acquisto')
                            ->where('notification_data->Tipo', 'Ricezione');
                    })
                    // Legacy fallback
                    ->orWhere('fatturapa_notification_id', 'like', '%-A-%')
                    ->orWhere('notification_type', 'like', 'passive.%');
                })
                ->count(),
        ];

        $recentInvoices = ReceivedInvoice::latest('received_at')
            ->limit(10)
            ->with('customer')
            ->get();

        return view('passive-invoices.dashboard', compact('stats', 'recentInvoices'));
    }

    /**
     * Lista tutte le fatture ricevute
     */
    public function index(Request $request): View
    {
        $perPage = $request->get('per_page', 15);
        $status = $request->get('status', null);
        $search = $request->get('search', null);

        $query = ReceivedInvoice::with('customer');

        if ($status) {
            $query->where('status', $status);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhere('supplier_name', 'like', "%{$search}%")
                  ->orWhere('supplier_vat', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%");
            });
        }

        $invoices = $query->latest('received_at')->paginate($perPage);

        return view('passive-invoices.index', compact('invoices', 'status', 'search'));
    }

    /**
     * Notifiche Pool: pagina spostata nel modulo dedicato /notifications.
     */
    public function notifications(Request $request): RedirectResponse
    {
        $params = [
            'category' => 'ricezione',
        ];

        if (is_string($request->get('status')) && trim((string) $request->get('status')) !== '') {
            $params['status'] = (string) $request->get('status');
        }
        if (is_string($request->get('search')) && trim((string) $request->get('search')) !== '') {
            $params['search'] = (string) $request->get('search');
        }
        if (is_string($request->get('per_page')) && trim((string) $request->get('per_page')) !== '') {
            $params['per_page'] = (string) $request->get('per_page');
        }

        return redirect()->route('notifications.index', $params);
    }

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
     * Scarica il file della singola notifica usando la URI del Pool e lo salva in storage.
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
        $path = 'fatturapa/pool/' . $fileName;

        try {
            if (!Storage::disk('local')->exists($path)) {
                $service = new FatturapaService();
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
     * Crea una ReceivedInvoice partendo dalla notifica Pool (bypass PAAL).
     * Richiede Direzione=Acquisto e Tipo=Ricezione.
     */
    public function importReceivedInvoiceFromPoolNotification(FatturapaNotification $notification): RedirectResponse
    {
        try {
            $invoice = $this->service->importReceivedInvoiceFromPoolNotification($notification);

            $notification->update(['received_invoice_id' => $invoice->id]);
            $notification->markAsProcessed();

            return redirect()
                ->route('passive-invoices.show', $invoice)
                ->with('success', 'Fattura passiva creata da Pool e collegata alla notifica.');
        } catch (\Throwable $e) {
            Log::warning('Import fattura passiva da Pool fallito', [
                'notification_id' => $notification->id,
                'fatturapa_notification_id' => $notification->fatturapa_notification_id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Import fallito: ' . $e->getMessage());
        }
    }

    /**
     * Mostra il dettaglio di una fattura ricevuta
     */
    public function show(ReceivedInvoice $invoice): View
    {
        $invoice->loadMissing(['serials.product', 'customer']);
        $attachments = $this->service->extractAttachments($invoice);

        $notifications = $invoice->fatturapaNotifications()
            ->latest('received_at')
            ->limit(50)
            ->get();

        $customers = Customer::query()
            ->orderBy('company_name')
            ->get(['id', 'company_name', 'vat_number']);

        $products = Product::query()
            ->orderBy('name')
            ->get(['id', 'name', 'sku']);

        return view('passive-invoices.show', compact('invoice', 'attachments', 'notifications', 'customers', 'products'));
    }

    /**
     * Scarica il file XML di una fattura ricevuta
     */
    public function downloadXml(ReceivedInvoice $invoice)
    {
        try {
            if (!Storage::disk('local')->exists($invoice->xml_file_path)) {
                return redirect()
                    ->back()
                    ->with('error', 'File XML non trovato');
            }

            $downloadName = $invoice->xml_file_name ?? ('Fattura_' . ($invoice->invoice_number ?: $invoice->id) . '.xml');
            $fullPath = Storage::disk('local')->path($invoice->xml_file_path);

            return response()->download($fullPath, $downloadName);

        } catch (\Exception $e) {
            Log::error('Errore nel download del file XML', [
                'invoice_id' => $invoice->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nel download del file');
        }
    }

    /**
     * Scarica tutte le fatture ricevute
     */
    public function downloadAll(Request $request): RedirectResponse
    {
        $correlationId = (string) Str::uuid();
        $startedAt = microtime(true);

        Log::withContext([
            'correlation_id' => $correlationId,
            'action' => 'passive-invoices.download-all',
        ]);

        // 1) Poll Pool notifications (sync) so this single click tests notification receiving too.
        $notificationsBefore = FatturapaNotification::count();
        $passivePendingBefore = FatturapaNotification::pending()
            ->where(function ($q) {
                $q->where(function ($qq) {
                    $qq->where('notification_data->Direzione', 'Acquisto')
                        ->where('notification_data->Tipo', 'Ricezione');
                })
                ->orWhere('fatturapa_notification_id', 'like', '%-A-%')
                ->orWhere('notification_type', 'like', 'passive.%');
            })
            ->count();

        Bus::dispatchSync(new PollFatturapaNotifications());

        $notificationsAfter = FatturapaNotification::count();
        $passivePendingAfter = FatturapaNotification::pending()
            ->where(function ($q) {
                $q->where(function ($qq) {
                    $qq->where('notification_data->Direzione', 'Acquisto')
                        ->where('notification_data->Tipo', 'Ricezione');
                })
                ->orWhere('fatturapa_notification_id', 'like', '%-A-%')
                ->orWhere('notification_type', 'like', 'passive.%');
            })
            ->count();

        $pollStats = [
            'new_notifications' => max(0, $notificationsAfter - $notificationsBefore),
            'passive_pending_before' => $passivePendingBefore,
            'passive_pending_after' => $passivePendingAfter,
        ];

        // 2) Download received invoices via PAAL (sync)
        $report = $this->service->downloadAllReceivedInvoicesReport();
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $report['duration_ms'] = $durationMs;

        $user = $request->user();
        $context = [
            'correlation_id' => $correlationId,
            'action' => 'passive-invoices.download-all',
            'actor' => [
                'user_id' => $user?->id,
                'email' => $user?->email,
                'name' => $user?->name,
            ],
            'request' => [
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'url' => $request->fullUrl(),
                'method' => $request->method(),
            ],
            'pool_poll' => $pollStats,
            'report' => $report,
        ];

        Log::info('Eseguito download-all fatture passive', $context);

        try {
            Mail::to('giovanni@labsoftware.it')->send(
                new PassiveInvoicesDownloadAllReportMail(
                    correlationId: $correlationId,
                    context: $context,
                )
            );
        } catch (\Throwable $e) {
            Log::error('Invio mail report download-all fallito', [
                'correlation_id' => $correlationId,
                'error' => $e->getMessage(),
            ]);
        }

        return redirect()
            ->back()
            ->with(
                'success',
                'Notifiche nuove: ' . ($pollStats['new_notifications'] ?? 0)
                    . ' (pending passive: ' . ($pollStats['passive_pending_after'] ?? 0) . ')'
                    . ' · Scaricate ' . ($report['downloaded_count'] ?? 0) . ' fatture ricevute'
            );
    }

    /**
     * Scarica (poll) tutte le notifiche dal Pool FatturaPA.
     *
     * Endpoint pensato per testare la ricezione notifiche anche quando PAAL è in errore.
     */
    public function downloadAllNotifications(Request $request): RedirectResponse
    {
        $correlationId = (string) Str::uuid();
        $startedAt = microtime(true);

        Log::withContext([
            'correlation_id' => $correlationId,
            'action' => 'passive-invoices.pool-download-all',
        ]);

        $beforeTotal = FatturapaNotification::count();
        $beforePendingPassive = FatturapaNotification::pending()
            ->where(function ($q) {
                $q->where(function ($qq) {
                    $qq->where('notification_data->Direzione', 'Acquisto')
                        ->where('notification_data->Tipo', 'Ricezione');
                })
                ->orWhere('fatturapa_notification_id', 'like', '%-A-%')
                ->orWhere('notification_type', 'like', 'passive.%');
            })
            ->count();

        Bus::dispatchSync(new PollFatturapaNotifications());

        $afterTotal = FatturapaNotification::count();
        $afterPendingPassive = FatturapaNotification::pending()
            ->where(function ($q) {
                $q->where(function ($qq) {
                    $qq->where('notification_data->Direzione', 'Acquisto')
                        ->where('notification_data->Tipo', 'Ricezione');
                })
                ->orWhere('fatturapa_notification_id', 'like', '%-A-%')
                ->orWhere('notification_type', 'like', 'passive.%');
            })
            ->count();

        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
        $stats = [
            'new_notifications' => max(0, $afterTotal - $beforeTotal),
            'pending_passive_before' => $beforePendingPassive,
            'pending_passive_after' => $afterPendingPassive,
            'duration_ms' => $durationMs,
        ];

        Log::info('Eseguito polling Pool (download notifiche)', [
            'correlation_id' => $correlationId,
            'stats' => $stats,
            'actor' => [
                'user_id' => $request->user()?->id,
                'email' => $request->user()?->email,
            ],
        ]);

        return redirect()
            ->back()
            ->with(
                'success',
                'Pool OK · Notifiche nuove: ' . ($stats['new_notifications'] ?? 0)
                    . ' (pending passive: ' . ($stats['pending_passive_after'] ?? 0) . ')'
                    . ' · ' . ($stats['duration_ms'] ?? 0) . 'ms'
            );
    }

    /**
     * Scarica i file collegati alle notifiche del Pool usando la URI.
     * Utile come fallback quando PAAL è in errore.
     */
    public function downloadNotificationFiles(Request $request): RedirectResponse
    {
        $startedAt = microtime(true);

        $pendingWithUriBefore = FatturapaNotification::query()
            ->where('status', 'pending')
            ->where(function ($q) {
                $q->where('notification_data->Direzione', 'Acquisto')
                    ->orWhere('fatturapa_notification_id', 'like', '%-A-%');
            })
            ->whereNotNull('notification_data->URI')
            ->where(function ($q) {
                $q->whereNull('file_path')->orWhere('file_path', '');
            })
            ->count();

        // Keep the action fast for the UI.
        Bus::dispatchSync(new DownloadPoolNotificationFiles(limit: 10, pendingOnly: true, onlyPassive: true));

        $pendingWithUriAfter = FatturapaNotification::query()
            ->where('status', 'pending')
            ->where(function ($q) {
                $q->where('notification_data->Direzione', 'Acquisto')
                    ->orWhere('fatturapa_notification_id', 'like', '%-A-%');
            })
            ->whereNotNull('notification_data->URI')
            ->where(function ($q) {
                $q->whereNull('file_path')->orWhere('file_path', '');
            })
            ->count();

        $downloaded = max(0, $pendingWithUriBefore - $pendingWithUriAfter);
        $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

        return redirect()
            ->back()
            ->with('success', 'File scaricati da Pool: ' . $downloaded . ' · ' . $durationMs . 'ms');
    }

    private function directionFromNotificationId(?string $id): ?string
    {
        if (!$id) {
            return null;
        }
        if (str_contains($id, '-A-')) {
            return 'A';
        }
        if (str_contains($id, '-V-')) {
            return 'V';
        }
        return null;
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

    /**
     * Processa tutte le fatture ricevute in sospeso
     */
    public function processAll(): RedirectResponse
    {
        try {
            $processed = $this->service->processPendingReceivedInvoices();

            return redirect()
                ->back()
                ->with('success', 'Elaborate ' . $processed . ' fatture ricevute');

        } catch (\Exception $e) {
            Log::error('Errore nel processing delle fatture ricevute', [
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore durante il processing delle fatture');
        }
    }

    /**
     * Processa una singola fattura ricevuta
     */
    public function process(ReceivedInvoice $invoice): RedirectResponse
    {
        try {
            $invoice->markAsProcessed();

            Log::info('Fattura ricevuta processata', [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
            ]);

            return redirect()
                ->back()
                ->with('success', 'Fattura processata con successo');

        } catch (\Exception $e) {
            Log::error('Errore nel processing della fattura', [
                'invoice_id' => $invoice->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nel processing della fattura');
        }
    }

    /**
     * Archivia una fattura ricevuta
     */
    public function archive(ReceivedInvoice $invoice): RedirectResponse
    {
        try {
            $invoice->markAsArchived();

            Log::info('Fattura ricevuta archiviata', [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
            ]);

            return redirect()
                ->back()
                ->with('success', 'Fattura archiviata');

        } catch (\Exception $e) {
            Log::error('Errore nell\'archiviazione della fattura', [
                'invoice_id' => $invoice->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nell\'archiviazione della fattura');
        }
    }

    /**
     * Archivia tutte le fatture ricevute processate
     */
    public function archiveAll(): RedirectResponse
    {
        try {
            $archived = $this->service->archiveOldReceivedInvoices(0);

            return redirect()
                ->back()
                ->with('success', 'Archiviate ' . $archived . ' fatture ricevute');

        } catch (\Exception $e) {
            Log::error('Errore nell\'archiviazione delle fatture', [
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nell\'archiviazione delle fatture');
        }
    }

    /**
     * Collega una fattura ricevuta a un cliente
     */
    public function linkCustomer(Request $request, ReceivedInvoice $invoice): RedirectResponse
    {
        try {
            $request->validate([
                'customer_id' => 'required|exists:customers,id',
            ]);

            $invoice->update(['customer_id' => $request->customer_id]);

            return redirect()
                ->back()
                ->with('success', 'Fattura collegata al cliente');

        } catch (\Exception $e) {
            Log::error('Errore nel collegamento della fattura', [
                'invoice_id' => $invoice->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nel collegamento della fattura');
        }
    }

    /**
     * Mostra le statistiche della fatturazione passiva
     */
    public function statistics(): View
    {
        $bySupplier = ReceivedInvoice::select('supplier_name', 'supplier_vat')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(total) as total_amount')
            ->groupBy('supplier_vat', 'supplier_name')
            ->orderByDesc('total_amount')
            ->get();

        $byMonth = ReceivedInvoice::selectRaw('DATE_TRUNC(\'month\', invoice_date) as month')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(total) as total_amount')
            ->groupByRaw('DATE_TRUNC(\'month\', invoice_date)')
            ->orderByDesc('month')
            ->get();

        $byStatus = ReceivedInvoice::select('status')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(total) as total_amount')
            ->groupBy('status')
            ->get();

        return view('passive-invoices.statistics', compact('bySupplier', 'byMonth', 'byStatus'));
    }
}
