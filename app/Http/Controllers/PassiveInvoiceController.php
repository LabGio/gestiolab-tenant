<?php

namespace App\Http\Controllers;

use App\Jobs\PollFatturapaNotifications;
use App\Jobs\DownloadPoolNotificationFiles;
use App\Models\CodiceIva;
use App\Models\ReceivedInvoice;
use App\Models\FatturapaNotification;
use App\Models\Supplier;
use App\Models\Product;
use App\Models\SupplierUnmatchedProduct;
use App\Models\TenantFatturapaSettings;
use App\Models\CompanySetting;
use App\Models\PianoDeiConti;
use App\Models\ReceivedInvoiceLine;
use App\Services\Accounting\AccountingService;
use App\Services\PassiveInvoiceService;
use App\Services\ProductMatchingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use App\Mail\PassiveInvoicesDownloadAllReportMail;
use App\Services\FatturapaService;

class PassiveInvoiceController extends Controller
{
    private PassiveInvoiceService $service;

    public function __construct(PassiveInvoiceService $service)
    {
        $this->middleware('auth');
        $this->service = $service;
    }

    protected function accountingService(): AccountingService
    {
        return app(AccountingService::class);
    }

    /**
     * Mostra il dashboard della fatturazione passiva
     */
    public function dashboard(): View
    {
        $matchStrategyStats = ReceivedInvoiceLine::query()
            ->selectRaw("COALESCE(match_strategy, 'none') as strategy")
            ->selectRaw('COUNT(*) as count')
            ->groupByRaw("COALESCE(match_strategy, 'none')")
            ->orderByDesc('count')
            ->get();

        $unmatchedStatusStats = SupplierUnmatchedProduct::query()
            ->select('status')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        $stats = [
            'received' => ReceivedInvoice::where('status', ReceivedInvoice::STATUS_RECEIVED)->count(),
            'partially_processed' => ReceivedInvoice::where('status', ReceivedInvoice::STATUS_PARTIALLY_PROCESSED)->count(),
            'processed' => ReceivedInvoice::where('status', ReceivedInvoice::STATUS_PROCESSED)->count(),
            'archived' => ReceivedInvoice::where('status', ReceivedInvoice::STATUS_ARCHIVED)->count(),
            'total_amount' => ReceivedInvoice::sum('total'),
            'pool_passive_pending' => FatturapaNotification::visibleToBusiness()->pending()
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
            'unmatched_open' => (int) ($unmatchedStatusStats[SupplierUnmatchedProduct::STATUS_OPEN]->count ?? 0),
            'unmatched_ignored' => (int) ($unmatchedStatusStats[SupplierUnmatchedProduct::STATUS_IGNORED]->count ?? 0),
            'unmatched_resolved' => (int) ($unmatchedStatusStats[SupplierUnmatchedProduct::STATUS_RESOLVED]->count ?? 0),
            'match_auto' => (int) $matchStrategyStats->whereIn('strategy', [
                ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_CODE_ALIAS,
                ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_SKU,
                ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_BARCODE,
                ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_DESCRIPTION_ALIAS,
            ])->sum('count'),
            'match_suggestions' => (int) $matchStrategyStats->where('strategy', ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION)->sum('count'),
        ];

        $recentInvoices = ReceivedInvoice::latest('received_at')
            ->limit(10)
            ->get();

        return view('passive-invoices.dashboard', compact('stats', 'recentInvoices', 'matchStrategyStats', 'unmatchedStatusStats'));
    }

    /**
     * Lista tutte le fatture ricevute
     */
    public function index(Request $request): View
    {
        $perPage = $request->get('per_page', 15);
        $status = $request->get('status', null);
        $search = $request->get('search', null);
        $supplierId = $request->get('supplier_id', null);

        $query = ReceivedInvoice::with(['supplier']);

        if ($status) {
            $query->where('status', $status);
        }

        if (!empty($supplierId)) {
            $query->where('supplier_id', $supplierId);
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

        $suppliers = Supplier::query()
            ->orderBy('company_name')
            ->get(['id', 'company_name', 'vat_number']);

        return view('passive-invoices.index', compact('invoices', 'status', 'search', 'suppliers', 'supplierId'));
    }

    public function unmatchedProducts(Request $request): View
    {
        $perPage = max(10, (int) $request->integer('per_page', 15));
        $search = trim((string) $request->get('search', ''));
        $supplierId = trim((string) $request->get('supplier_id', ''));

        $status = trim((string) $request->get('status', SupplierUnmatchedProduct::STATUS_OPEN));

        $query = SupplierUnmatchedProduct::query()->with('supplier');

        if ($status !== '') {
            $query->where('status', $status);
        }

        if ($supplierId !== '' && ctype_digit($supplierId)) {
            $query->where('supplier_id', (int) $supplierId);
        }

        if ($search !== '') {
            $query->where('description', 'like', '%' . $search . '%');
        }

        $rows = $query
            ->orderByDesc('occurrences')
            ->orderByDesc('last_seen_at')
            ->paginate($perPage)
            ->withQueryString();

        $matcher = app(ProductMatchingService::class);
        $rows->getCollection()->transform(function (SupplierUnmatchedProduct $row) use ($matcher) {
            $context = is_array($row->sample_context ?? null) ? $row->sample_context : [];
            $row->setAttribute('review_context', $context);
            $row->setAttribute('suggestions', $matcher->suggestProductsForDescription((string) $row->description, 3));

            return $row;
        });

        $suppliers = Supplier::query()
            ->orderBy('company_name')
            ->get(['id', 'company_name', 'vat_number']);

        $products = Product::query()
            ->orderBy('name')
            ->get(['id', 'name', 'sku']);

        $stats = [
            'open_rows' => SupplierUnmatchedProduct::query()->where('status', SupplierUnmatchedProduct::STATUS_OPEN)->count(),
            'suppliers' => SupplierUnmatchedProduct::query()->distinct('supplier_id')->count('supplier_id'),
            'high_frequency' => SupplierUnmatchedProduct::query()->where('status', SupplierUnmatchedProduct::STATUS_OPEN)->where('occurrences', '>=', 3)->count(),
            'ignored_rows' => SupplierUnmatchedProduct::query()->where('status', SupplierUnmatchedProduct::STATUS_IGNORED)->count(),
            'resolved_rows' => SupplierUnmatchedProduct::query()->where('status', SupplierUnmatchedProduct::STATUS_RESOLVED)->count(),
        ];

        return view('passive-invoices.unmatched-products', compact('rows', 'suppliers', 'products', 'search', 'supplierId', 'status', 'stats'));
    }

    public function resolveUnmatchedProduct(Request $request, SupplierUnmatchedProduct $unmatched): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
        ]);

        try {
            app(ProductMatchingService::class)->resolveUnmatchedProduct($unmatched, (int) $data['product_id']);

            return redirect()
                ->back()
                ->with('success', 'Prodotto non agganciato risolto e appreso per il fornitore.');
        } catch (\Throwable $e) {
            Log::warning('Risoluzione prodotto non agganciato fallita', [
                'unmatched_id' => $unmatched->id,
                'supplier_id' => $unmatched->supplier_id,
                'error' => class_basename($e),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore durante la risoluzione: ' . $e->getMessage());
        }
    }

    public function ignoreUnmatchedProduct(SupplierUnmatchedProduct $unmatched): RedirectResponse
    {
        try {
            app(ProductMatchingService::class)->ignoreUnmatchedProduct($unmatched);

            return redirect()
                ->back()
                ->with('success', 'Riga esclusa dalla coda review come non prodotto di magazzino.');
        } catch (\Throwable $e) {
            Log::warning('Esclusione prodotto non agganciato fallita', [
                'unmatched_id' => $unmatched->id,
                'supplier_id' => $unmatched->supplier_id,
                'error' => class_basename($e),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore durante l\'esclusione: ' . $e->getMessage());
        }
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
        if ($path !== '') {
            \App\Services\TenantFatturapaStorage::assertDocumentPath($path, 'pool', $notification);
        }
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
        $path = \App\Services\TenantFatturapaStorage::documentPath('pool', $fileName, $notification);

        try {
            if (!Storage::disk('local')->exists($path)) {
                $service = new FatturapaService();
                $content = $service->downloadFile($uri);

                if (!is_string($content) || $content === '') {
                    return redirect()
                        ->back()
                        ->with('error', 'Download fallito (file vuoto o non disponibile)');
                }

                if (!Storage::disk('local')->put($path, $content)) {
                    throw new \RuntimeException('Impossibile salvare il file della notifica.');
                }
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
                'error' => class_basename($e),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore durante il download del file della notifica.');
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
                'error' => class_basename($e),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Importazione della fattura passiva fallita.');
        }
    }

    /**
     * Mostra il dettaglio di una fattura ricevuta
     */
    public function show(ReceivedInvoice $invoice): View
    {
        $invoice->loadMissing([
            'serials.product',
            'supplier',
            'primaNote.movimenti.conto',
            'scadenze',
            'pagamenti',
            'lines.product',
            'lines.conto',
            'lines.codiceIva',
        ]);
        $attachments = $this->service->extractAttachments($invoice);

        $notifications = $invoice->fatturapaNotifications()
            ->visibleToBusiness()
            ->latest('received_at')
            ->limit(50)
            ->get();

        $products = Product::query()
            ->orderBy('name')
            ->get(['id', 'name', 'sku', 'description']);

        $serialProducts = $invoice->lines
            ->pluck('product')
            ->filter()
            ->unique('id')
            ->sortBy('name')
            ->values();

        $conti = collect();
        $codiciIva = collect();
        if (app(\App\Services\TenantFeatures::class)->enabled('accounting')) {
            $company = CompanySetting::active();
            $piano = PianoDeiConti::defaultFor($company);
            $conti = $this->buildPostableAccountsForSelect($piano);
            $codiciIva = CodiceIva::query()
                ->where('is_active', true)
                ->whereIn('scope', [CodiceIva::SCOPE_PURCHASE, CodiceIva::SCOPE_BOTH])
                ->orderBy('code')
                ->get(['id', 'code', 'description', 'rate', 'nature', 'special_rule']);
        }

            $reopenAnalysis = $this->service->analyzeReopenReceivedInvoice($invoice);

            return view('passive-invoices.show', compact('invoice', 'attachments', 'notifications', 'products', 'serialProducts', 'conti', 'codiciIva', 'reopenAnalysis'));
    }

    /**
     * Scarica il file XML di una fattura ricevuta
     */
    public function downloadXml(ReceivedInvoice $invoice)
    {
        if ($invoice->xml_file_path) {
            \App\Services\TenantFatturapaStorage::assertReceivedPath($invoice->xml_file_path, $invoice);
        }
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
                'error' => class_basename($e),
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

        // 1) Poll Pool notifications (sync) so this single click tests notification receiving too.
        $notificationsBefore = FatturapaNotification::visibleToBusiness()->count();
        $passivePendingBefore = FatturapaNotification::visibleToBusiness()->pending()
            ->where(function ($q) {
                $q->where(function ($qq) {
                    $qq->where('notification_data->Direzione', 'Acquisto')
                        ->where('notification_data->Tipo', 'Ricezione');
                })
                ->orWhere('fatturapa_notification_id', 'like', '%-A-%')
                ->orWhere('notification_type', 'like', 'passive.%');
            })
            ->count();

        Bus::dispatchSync(new PollFatturapaNotifications(app(\App\Services\TenantContext::class)->current()->id));

        $notificationsAfter = FatturapaNotification::visibleToBusiness()->count();
        $passivePendingAfter = FatturapaNotification::visibleToBusiness()->pending()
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
                'url' => $request->route()?->uri() ?? '[unmatched]',
                'method' => $request->method(),
            ],
            'pool_poll' => $pollStats,
            'report' => $report,
        ];

        Log::info('Eseguito download-all fatture passive', [
            'tenant_id' => app(\App\Services\TenantContext::class)->current()->getKey(),
            'correlation_id' => $correlationId,
            'action' => 'passive-invoices.download-all',
            'actor_id' => $user?->id,
            'pool_poll' => $pollStats,
            'downloaded_count' => $report['downloaded_count'] ?? 0,
            'errors_count' => $report['errors_count'] ?? 0,
            'duration_ms' => $durationMs,
        ]);

        $settings = TenantFatturapaSettings::current();
        $mailFailed = false;
        if ($settings->notifications_enabled) {
            if (!$settings->notification_email) {
                throw new \LogicException('Indirizzo notifiche FatturaPA aziendale non configurato.');
            }
            try {
                Mail::to($settings->notification_email)->send(
                    new PassiveInvoicesDownloadAllReportMail(
                        correlationId: $correlationId,
                        context: $context,
                    )
                );
            } catch (\Throwable $e) {
                $mailFailed = true;
                Log::error('Invio mail report download-all fallito', [
                    'correlation_id' => $correlationId,
                    'exception' => class_basename($e),
                ]);
            }
        }

        return redirect()
            ->back()
            ->with(
                $mailFailed || ($report['errors_count'] ?? 0) > 0 ? 'warning' : 'success',
                'Notifiche nuove: ' . ($pollStats['new_notifications'] ?? 0)
                    . ' (pending passive: ' . ($pollStats['passive_pending_after'] ?? 0) . ')'
                    . ' · Scaricate ' . ($report['downloaded_count'] ?? 0) . ' fatture ricevute'
                    . (($report['errors_count'] ?? 0) > 0 ? ' · Errori nel download: ' . $report['errors_count'] . '.' : '')
                    . ($mailFailed ? ' · Invio del report email non riuscito.' : '')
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

        $beforeTotal = FatturapaNotification::visibleToBusiness()->count();
        $beforePendingPassive = FatturapaNotification::visibleToBusiness()->pending()
            ->where(function ($q) {
                $q->where(function ($qq) {
                    $qq->where('notification_data->Direzione', 'Acquisto')
                        ->where('notification_data->Tipo', 'Ricezione');
                })
                ->orWhere('fatturapa_notification_id', 'like', '%-A-%')
                ->orWhere('notification_type', 'like', 'passive.%');
            })
            ->count();

        Bus::dispatchSync(new PollFatturapaNotifications(app(\App\Services\TenantContext::class)->current()->id));

        $afterTotal = FatturapaNotification::visibleToBusiness()->count();
        $afterPendingPassive = FatturapaNotification::visibleToBusiness()->pending()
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
            'tenant_id' => app(\App\Services\TenantContext::class)->current()->getKey(),
            'correlation_id' => $correlationId,
            'action' => 'passive-invoices.pool-download-all',
            'stats' => $stats,
            'actor_id' => $request->user()?->id,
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

        $pendingWithUriBefore = FatturapaNotification::visibleToBusiness()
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
        Bus::dispatchSync(new DownloadPoolNotificationFiles(
            app(\App\Services\TenantContext::class)->current()->id,
            limit: 10, pendingOnly: true, onlyPassive: true,
        ));

        $pendingWithUriAfter = FatturapaNotification::visibleToBusiness()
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

    private function buildPostableAccountsForSelect(PianoDeiConti $piano)
    {
        $allConti = $piano->conti()
            ->where('is_active', true)
            ->orderBy('code')
            ->get(['id', 'parent_id', 'code', 'name', 'is_postable']);

        $contiById = $allConti->keyBy('id');
        $pathCache = [];

        $buildPath = function (int $contoId) use (&$buildPath, &$pathCache, $contiById): array {
            if (isset($pathCache[$contoId])) {
                return $pathCache[$contoId];
            }

            $conto = $contiById->get($contoId);
            if (! $conto) {
                return [];
            }

            $path = [];
            if ($conto->parent_id && $contiById->has($conto->parent_id)) {
                $path = $buildPath((int) $conto->parent_id);
            }

            $path[] = $conto->code . ' ' . $conto->name;

            return $pathCache[$contoId] = $path;
        };

        return $allConti
            ->filter(fn ($conto) => $conto->is_postable)
            ->map(function ($conto) use ($buildPath) {
                $path = $buildPath((int) $conto->id);
                $parentPath = array_slice($path, 0, -1);

                $conto->select_label = $conto->code . ' — ' . $conto->name;
                $conto->select_hint = empty($parentPath) ? null : implode(' > ', $parentPath);

                return $conto;
            })
            ->values();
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
                'error' => class_basename($e),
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
            // Applica (se abilitato riga-per-riga) il carico di magazzino prima di marcare processata.
            $invReport = $this->service->applyInventoryMovementsForReceivedInvoice($invoice);

            $invoice->refreshProcessingStatus();

            Log::info('Fattura ricevuta processata', [
                'invoice_id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
            ]);

            return redirect()
                ->back()
                ->with('success', 'Stato fattura aggiornato a ' . strtoupper((string) $invoice->fresh()->status) . '. Magazzino: carichi ' . ($invReport['created'] ?? 0) . ', saltati ' . ($invReport['skipped'] ?? 0) . '.');

        } catch (\Exception $e) {
            Log::error('Errore nel processing della fattura', [
                'invoice_id' => $invoice->id,
                'error' => class_basename($e),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nel processing della fattura');
        }
    }

    /**
     * Rilegge l'XML salvato e sincronizza le righe (DettaglioLinee).
     * Mantiene eventuali override manuali (mode=manual) sulle righe già esistenti.
     */
    public function syncLines(ReceivedInvoice $invoice): RedirectResponse
    {
        try {
            $this->service->syncLinesFromStoredXml($invoice);
            $invoice->refreshProcessingStatus();

            return redirect()->back()->with('success', 'Righe sincronizzate da XML.');
        } catch (\Throwable $e) {
            Log::warning('Sync righe fallito', [
                'invoice_id' => $invoice->id,
                'error' => class_basename($e),
            ]);

            return redirect()->back()->with('error', 'Sync righe fallito: ' . $e->getMessage());
        }
    }

    /**
     * Salva mapping manuale per conto/prodotto e toggle magazzino.
     */
    public function updateLines(Request $request, ReceivedInvoice $invoice): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'lines' => ['required', 'array'],
            'lines.*.conto_id' => ['nullable', 'integer', 'exists:conti,id'],
            'lines.*.codice_iva_id' => ['nullable', 'integer', 'exists:codici_iva,id'],
            'lines.*.product_id' => [
                'nullable',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if ($value === '__new__') {
                        return;
                    }
                    if ($value === '__none__') {
                        return;
                    }
                    if (!ctype_digit((string) $value)) {
                        $fail('Prodotto non valido.');
                        return;
                    }
                    if (!Product::query()->whereKey((int) $value)->exists()) {
                        $fail('Prodotto non trovato.');
                    }
                },
            ],
            'lines.*.new_product_name' => ['nullable', 'string', 'max:190'],
            'lines.*.inventory_enabled' => ['nullable'],
            'lines.*.inventory_qty' => ['nullable', 'numeric', 'min:0.001', 'regex:/^\d+(\.\d{1,3})?$/'],
            'lines.*.accounting_mode' => ['nullable', 'in:auto,manual'],
            'lines.*.inventory_mode' => ['nullable', 'in:auto,manual'],
        ]);

        $data = $validator->validate();

        $linesInput = (array) ($data['lines'] ?? []);
        $updated = 0;
        $createdProducts = 0;

        foreach ($linesInput as $lineId => $row) {
            $line = ReceivedInvoiceLine::query()->where('received_invoice_id', $invoice->id)->find($lineId);
            if (!$line) {
                continue;
            }

            $originalProductId = $line->product_id;

            $productInput = $row['product_id'] ?? null;
            $previousProductId = $line->product_id ? (int) $line->product_id : null;
            $isNoProduct = $productInput === '__none__';
            if ($productInput === '__new__') {
                // Determina la qty di magazzino prima di creare il prodotto.
                $qty = null;
                if (array_key_exists('inventory_qty', $row) && $row['inventory_qty'] !== null) {
                    $qty = round((float) $row['inventory_qty'], 3);
                } elseif ($line->quantita !== null) {
                    $q = round((float) $line->quantita, 3);
                    if ($q > 0) {
                        $qty = $q;
                    }
                }

                if (!$qty || $qty <= 0) {
                    return redirect()->back()->with('error', 'Per creare un nuovo prodotto devi indicare una quantità di magazzino valida (o avere una quantità valida nel file XML).');
                }

                // Nome e descrizione: partono dalla descrizione della riga XML.
                $baseName = trim((string) ($line->descrizione ?? ''));
                if ($baseName === '') {
                    // Fallback (se XML non ha descrizione): usa input manuale o default.
                    $baseName = trim((string) ($row['new_product_name'] ?? ''));
                }
                if ($baseName === '') {
                    $baseName = 'Prodotto da fattura ' . ($invoice->invoice_number ?: ('ID ' . $invoice->id));
                }

                $description = $baseName;

                // Accoda CodiceArticolo (se presente). Se ci sono più codici, usiamo meta.
                $codes = [];
                if (!empty($line->product_code)) {
                    $codes[] = trim((string) (($line->product_code_type ? ($line->product_code_type . ' ') : '') . $line->product_code));
                }
                $meta = is_array($line->meta ?? null) ? $line->meta : [];
                $metaCodes = $meta['codici_articolo'] ?? [];
                if (is_array($metaCodes)) {
                    foreach ($metaCodes as $c) {
                        if (!is_array($c)) {
                            continue;
                        }
                        $t = trim((string) ($c['tipo'] ?? ''));
                        $v = trim((string) ($c['valore'] ?? ''));
                        $label = trim($t . ' ' . $v);
                        if ($label !== '') {
                            $codes[] = $label;
                        }
                    }
                }
                $codes = array_values(array_unique(array_filter($codes, fn ($v) => $v !== '')));
                if (!empty($codes)) {
                    $description .= "\nCodiceArticolo: " . implode(', ', $codes);
                }

                // Accoda AltriDatiGestionali (se presenti)
                $agd = $meta['altri_dati_gestionali'] ?? [];
                $agdLines = [];
                if (is_array($agd)) {
                    foreach ($agd as $a) {
                        if (!is_array($a)) {
                            continue;
                        }
                        $tipo = trim((string) ($a['tipo_dato'] ?? ''));
                        $rt = trim((string) ($a['riferimento_testo'] ?? ''));
                        $rn = trim((string) ($a['riferimento_numero'] ?? ''));
                        $rd = trim((string) ($a['riferimento_data'] ?? ''));

                        $parts = [];
                        if ($tipo !== '') {
                            $parts[] = $tipo;
                        }
                        if ($rt !== '') {
                            $parts[] = 'Testo=' . $rt;
                        }
                        if ($rn !== '') {
                            $parts[] = 'Numero=' . $rn;
                        }
                        if ($rd !== '') {
                            $parts[] = 'Data=' . $rd;
                        }

                        if (!empty($parts)) {
                            $agdLines[] = implode(' · ', $parts);
                        }
                    }
                }
                if (!empty($agdLines)) {
                    $description .= "\nAltriDatiGestionali: " . implode('; ', $agdLines);
                }

                $costPrice = 0.0;
                if ($line->prezzo_unitario !== null) {
                    $costPrice = (float) $line->prezzo_unitario;
                } elseif ($line->imponibile !== null && $qty > 0) {
                    $costPrice = ((float) $line->imponibile) / $qty;
                }
                $costPrice = round(max(0, $costPrice), 2);

                $vatRate = $line->aliquota_iva !== null ? (float) $line->aliquota_iva : 22.0;
                $vatRate = round(max(0, $vatRate), 2);

                // SKU/barcode must be unique and non-null.
                do {
                    $sku = 'AUTO-RI' . $invoice->id . '-L' . $line->id . '-' . Str::upper(Str::random(4));
                } while (Product::query()->where('sku', $sku)->exists());

                do {
                    $barcode = 'AUTO' . Str::upper(Str::random(12));
                } while (Product::query()->where('barcode', $barcode)->exists());

                $product = Product::create([
                    'sku' => $sku,
                    'barcode' => $barcode,
                    'name' => Str::limit($baseName, 190, ''),
                    'description' => $description,
                    'cost_price' => $costPrice,
                    'selling_price' => $costPrice,
                    'vat_rate' => $vatRate,
                    'stock' => 0,
                    'is_active' => true,
                ]);

                $row['product_id'] = (string) $product->id;
                $createdProducts++;

                // Se scelto nuovo prodotto, di default intendiamo caricare magazzino.
                $row['inventory_enabled'] = 1;
                $row['inventory_qty'] = $qty;
                $row['inventory_mode'] = 'manual';
            }

            if ($isNoProduct) {
                $row['product_id'] = null;
                $row['inventory_enabled'] = 0;
                $row['inventory_qty'] = null;
                $row['inventory_mode'] = 'manual';
            }

            $line->conto_id = $row['conto_id'] ?? null;
            $line->codice_iva_id = $row['codice_iva_id'] ?? null;
            $line->product_id = ($row['product_id'] ?? null) !== null && $row['product_id'] !== '' ? (int) $row['product_id'] : null;
            $line->inventory_enabled = array_key_exists('inventory_enabled', $row) ? (bool) $row['inventory_enabled'] : false;
            if (array_key_exists('inventory_qty', $row)) {
                $line->inventory_qty = $row['inventory_qty'] !== null ? round((float) $row['inventory_qty'], 3) : null;
            }

            if (isset($row['accounting_mode'])) {
                $line->accounting_mode = $row['accounting_mode'];
            } elseif (array_key_exists('conto_id', $row)) {
                $line->accounting_mode = 'manual';
            }

            if (isset($row['inventory_mode'])) {
                $line->inventory_mode = $row['inventory_mode'];
            } elseif (array_key_exists('product_id', $row) || array_key_exists('inventory_enabled', $row) || array_key_exists('inventory_qty', $row)) {
                $line->inventory_mode = 'manual';
            }

            $meta = is_array($line->meta) ? $line->meta : [];
            if ($isNoProduct) {
                $meta['product_match'] = [
                    'source' => 'no_product',
                    'matched_at' => now()->toIso8601String(),
                ];
                $line->meta = $meta;
            } elseif (data_get($meta, 'product_match.source') === 'no_product') {
                unset($meta['product_match']);
                $line->meta = $meta;
            }

            $selectedProductId = $line->product_id ? (int) $line->product_id : null;
            if (! $isNoProduct && array_key_exists('product_id', $row) && $selectedProductId !== $previousProductId) {
                $meta = is_array($line->meta) ? $line->meta : [];
                $meta['product_match'] = [
                    'source' => 'manual',
                    'matched_at' => now()->toIso8601String(),
                ];
                $line->meta = $meta;
            }

            $line->save();

            if ($line->product_id) {
                try {
                    app(ProductMatchingService::class)->confirmLineMatch($invoice, $line, (int) $line->product_id);
                } catch (\Throwable $e) {
                    // ignore: never block save on alias issues
                }
            }

            if ($productInput === '__new__' && $line->product_id) {
                $line->match_strategy = ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_NEW_PRODUCT;
                $line->match_confidence = 100;
                $line->match_explanation = 'Nuovo prodotto creato da questa riga e associato automaticamente.';
                $line->save();
            } elseif ($line->product_id && (int) $originalProductId !== (int) $line->product_id) {
                $line->match_strategy = ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_CONFIRMED;
                $line->match_confidence = 100;
                $line->match_explanation = 'Prodotto selezionato manualmente dall\'utente e appreso per il fornitore.';
                $line->save();
            } elseif (!$line->product_id && $originalProductId) {
                $line->match_strategy = ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_UNASSIGNED;
                $line->match_confidence = null;
                $line->match_explanation = 'Associazione prodotto rimossa manualmente.';
                $line->save();
            }

            $updated++;
        }

        // Dopo il salvataggio righe applichiamo sempre i movimenti di magazzino.
        // L'operazione è idempotente grazie al vincolo di unicità su received_invoice_line_id.
        $inventoryReport = null;
        $inventorySucceeded = true;
        try {
            $inventoryReport = $this->service->applyInventoryMovementsForReceivedInvoice($invoice);
        } catch (\Throwable $e) {
            $inventorySucceeded = false;
            Log::warning('Applicazione magazzino post-salvataggio righe fallita', [
                'invoice_id' => $invoice->id,
                'error' => class_basename($e),
            ]);
        }

        // Se contabilità attiva, rigenera la prima nota (ordinaria) per ripartizione per conti.
        $accountingSucceeded = true;
        if (app(\App\Services\TenantFeatures::class)->enabled('accounting')) {
            try {
                $svc = $this->accountingService();
                $company = CompanySetting::active();
                $primaNota = $svc->registerPrimaNotaFromReceivedInvoice($invoice, $company);
                $svc->generateDoubleEntryForReceivedInvoice($primaNota, $invoice, $company);
                $svc->assertBalanced($primaNota);
            } catch (\Throwable $e) {
                $accountingSucceeded = false;
                Log::warning('Rigenerazione contabilità da righe fallita', [
                    'invoice_id' => $invoice->id,
                    'error' => class_basename($e),
                ]);
            }
        }

        $previousStatus = $invoice->status;
        if ($inventorySucceeded && $accountingSucceeded) {
            $invoice->refreshProcessingStatus();
        }

        $msg = 'Aggiornate ' . $updated . ' righe.';
        if ($createdProducts > 0) {
            $msg .= ' Creati ' . $createdProducts . ' nuovi prodotti.';
        }
        if (is_array($inventoryReport)) {
            $msg .= ' Magazzino aggiornato: carichi ' . ($inventoryReport['created'] ?? 0) . ', saltati ' . ($inventoryReport['skipped'] ?? 0) . '.';
        }
        if ($invoice->fresh()->status !== $previousStatus) {
            $msg .= ' Stato fattura aggiornato a ' . strtoupper((string) $invoice->fresh()->status) . '.';
        } elseif ($invoice->status === ReceivedInvoice::STATUS_RECEIVED && (! $inventorySucceeded || ! $accountingSucceeded)) {
            $msg .= ' Stato fattura lasciato su RICEVUTA per errori nelle elaborazioni automatiche.';
        }

        return redirect()->back()->with('success', $msg);
    }

    public function applyInventory(ReceivedInvoice $invoice): RedirectResponse
    {
        try {
            $report = $this->service->applyInventoryMovementsForReceivedInvoice($invoice);
            return redirect()->back()->with('success', 'Magazzino: carichi ' . ($report['created'] ?? 0) . ', saltati ' . ($report['skipped'] ?? 0) . '.');
        } catch (\Throwable $e) {
            Log::warning('Applicazione magazzino fallita', [
                'invoice_id' => $invoice->id,
                'error' => class_basename($e),
            ]);
            return redirect()->back()->with('error', 'Errore magazzino: ' . $e->getMessage());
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
                'error' => class_basename($e),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nell\'archiviazione della fattura');
        }
    }

    public function reopen(ReceivedInvoice $invoice): RedirectResponse
    {
        $originalStatus = (string) $invoice->status;

        try {
            $analysis = $this->service->analyzeReopenReceivedInvoice($invoice);
            $report = $this->service->reopenReceivedInvoice($invoice);

            $this->auditWorkflowAction('Passive invoice reopened', $invoice->fresh(), [
                'original_status' => $originalStatus,
                'new_status' => ReceivedInvoice::STATUS_RECEIVED,
                'analysis' => [
                    'payments_count' => $analysis['payments_count'] ?? 0,
                    'payments_total' => $analysis['payments_total'] ?? 0,
                    'payment_prima_note_count' => $analysis['payment_prima_note_count'] ?? 0,
                    'movements_count' => $analysis['movements_count'] ?? 0,
                    'serials_count' => $analysis['serials_count'] ?? 0,
                ],
                'report' => $report,
            ]);

            return redirect()
                ->back()
                ->with('success', 'Fattura riportata a RICEVUTA. Magazzino annullato: ' . ($report['reverted_movements'] ?? 0) . ' movimenti. Pagamenti rimossi: ' . ($report['deleted_payments'] ?? 0) . '. Scadenze eliminate: ' . ($report['deleted_scadenze'] ?? 0) . '. Righe da riclassificare: ' . ($report['reset_lines'] ?? 0) . '.');
        } catch (\Throwable $e) {
            Log::warning('Riapertura fattura ricevuta fallita', [
                'invoice_id' => $invoice->id,
                'error' => class_basename($e),
            ]);

            $this->auditWorkflowAction('Passive invoice reopen blocked', $invoice, [
                'original_status' => $originalStatus,
                'error' => class_basename($e),
            ], 'warning');

            return redirect()
                ->back()
                ->with('error', 'Riapertura non eseguita: ' . $e->getMessage());
        }
    }

    private function auditWorkflowAction(string $message, ReceivedInvoice $invoice, array $data = [], string $level = 'info'): void
    {
        $actor = request()->user();

        Log::channel(config('audit.channel', 'audit'))->{$level}($message, [
            'actor' => $actor ? [
                'type' => $actor::class,
                'id' => (string) $actor->getKey(),
                'email' => $actor->email ?? null,
                'name' => $actor->name ?? null,
            ] : null,
            'model' => [
                'type' => ReceivedInvoice::class,
                'id' => (string) $invoice->getKey(),
            ],
            'request' => [
                'ip' => request()->ip(),
                'method' => request()->method(),
                'url' => request()->route()?->uri() ?? '[unmatched]',
                'user_agent' => request()->userAgent(),
                'request_id' => request()->headers->get('X-Request-Id'),
            ],
            'data' => array_merge([
                'invoice_number' => $invoice->invoice_number,
                'supplier_name' => $invoice->supplier_name,
                'supplier_vat' => $invoice->supplier_vat,
                'invoice_status' => $invoice->status,
            ], $data),
        ]);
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
                'error' => class_basename($e),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nell\'archiviazione delle fatture');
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

        $monthExpression = "DATE_FORMAT(invoice_date, '%Y-%m-01')";

        $byMonth = ReceivedInvoice::selectRaw($monthExpression . ' as month')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(total) as total_amount')
            ->groupByRaw($monthExpression)
            ->orderByRaw($monthExpression . ' DESC')
            ->get();

        $byStatus = ReceivedInvoice::select('status')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(total) as total_amount')
            ->groupBy('status')
            ->get();

        $matchByStrategy = ReceivedInvoiceLine::query()
            ->selectRaw("COALESCE(match_strategy, 'none') as strategy")
            ->selectRaw('COUNT(*) as count')
            ->groupByRaw("COALESCE(match_strategy, 'none')")
            ->orderByDesc('count')
            ->get();

        $matchSummary = [
            'total_lines' => (int) ReceivedInvoiceLine::query()->count(),
            'matched_auto' => (int) ReceivedInvoiceLine::query()->whereIn('match_strategy', [
                ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_CODE_ALIAS,
                ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_SKU,
                ReceivedInvoiceLine::MATCH_STRATEGY_PRODUCT_BARCODE,
                ReceivedInvoiceLine::MATCH_STRATEGY_SUPPLIER_DESCRIPTION_ALIAS,
            ])->count(),
            'suggestions' => (int) ReceivedInvoiceLine::query()->where('match_strategy', ReceivedInvoiceLine::MATCH_STRATEGY_FUZZY_SUGGESTION)->count(),
            'manual' => (int) ReceivedInvoiceLine::query()->whereIn('match_strategy', [
                ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_CONFIRMED,
                ReceivedInvoiceLine::MATCH_STRATEGY_MANUAL_NEW_PRODUCT,
            ])->count(),
        ];

        $unmatchedByStatus = SupplierUnmatchedProduct::query()
            ->select('status')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        return view('passive-invoices.statistics', compact('bySupplier', 'byMonth', 'byStatus', 'matchByStrategy', 'matchSummary', 'unmatchedByStatus'));
    }
}
