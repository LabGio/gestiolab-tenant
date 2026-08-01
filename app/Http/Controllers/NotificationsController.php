<?php

namespace App\Http\Controllers;

use App\Models\FatturapaNotification;
use App\Models\CreditNote;
use App\Models\ReceivedInvoice;
use App\Services\PassiveInvoiceService;
use App\Services\FatturapaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\Process\Process;

class NotificationsController extends Controller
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

    public function index(Request $request): View
    {
        $status = $request->get('status', 'pending');
        $search = $request->get('search', null);
        $categoryRaw = (string) $request->get('category', '');
        $category = mb_strtolower(trim($categoryRaw));
        if (in_array($category, ['ricezione', 'ricev', 'receipts', 'acquisto'], true)) {
            $category = 'ricezione';
        } elseif (in_array($category, ['metadati', 'meta', 'metadata', 'meta-dati'], true)) {
            $category = 'metadati';
        } else {
            $category = '';
        }

        $perPage = (int) ($request->get('per_page') ?? $request->get('per_page_other', 50));
        $perPage = max(5, min(200, $perPage));

        $applyCommonFilters = function ($query) use ($status, $search) {
            if (in_array($status, ['pending', 'processed', 'failed'], true)) {
                $query->where('status', $status);
            }

            if (is_string($search) && trim($search) !== '') {
                $needle = trim($search);
                $query->where(function ($q) use ($needle) {
                    $q->where('fatturapa_notification_id', 'like', "%{$needle}%")
                        ->orWhere('file_name', 'like', "%{$needle}%")
                        ->orWhere('description', 'like', "%{$needle}%")
                        ->orWhere('notification_type', 'like', "%{$needle}%")
                        ->orWhereRaw('LOWER(CAST(notification_data AS CHAR)) LIKE ?', ['%' . mb_strtolower($needle) . '%'])
                        ->orWhereHas('receivedInvoice', function ($receivedInvoiceQuery) use ($needle) {
                            $receivedInvoiceQuery
                                ->where('supplier_name', 'like', "%{$needle}%")
                                ->orWhere('supplier_vat', 'like', "%{$needle}%")
                                ->orWhere('invoice_number', 'like', "%{$needle}%")
                                ->orWhereHas('supplier', function ($supplierQuery) use ($needle) {
                                    $supplierQuery
                                        ->where('company_name', 'like', "%{$needle}%")
                                        ->orWhere('vat_number', 'like', "%{$needle}%");
                                });
                        });
                });
            }

            return $query;
        };

        $stats = [
            'purchase_receipts_pending' => FatturapaNotification::query()
                ->where('status', 'pending')
                ->whereNull('parent_notification_id')
                ->where('notification_data->Direzione', 'Acquisto')
                ->where('notification_data->Tipo', 'Ricezione')
                ->count(),
            'sale_metadata_pending' => FatturapaNotification::query()
                ->where('status', 'pending')
                ->whereNull('parent_notification_id')
                ->where('notification_data->Direzione', 'Vendita')
                ->where(function ($q) {
                    $q->where('notification_data->Tipo', 'MetaDati')
                        ->orWhere('notification_data->Tipo', 'Metadati');
                })
                ->count(),
            'other_pending' => FatturapaNotification::query()
                ->where('status', 'pending')
                ->whereNull('parent_notification_id')
                ->whereNot(function ($q) {
                    $q->where('notification_data->Direzione', 'Acquisto')
                        ->where('notification_data->Tipo', 'Ricezione');
                })
                ->whereNot(function ($q) {
                    $q->where('notification_data->Direzione', 'Vendita')
                        ->where(function ($t) {
                            $t->where('notification_data->Tipo', 'MetaDati')
                                ->orWhere('notification_data->Tipo', 'Metadati');
                        });
                })
                ->count(),
        ];

        $query = FatturapaNotification::query()
            ->with(['invoice', 'creditNote', 'receivedInvoice.supplier', 'purchaseMetadata'])
            ->whereNull('parent_notification_id');
        $applyCommonFilters($query);

        $invoiceId = $request->get('invoice_id');
        if (is_numeric($invoiceId)) {
            $query->where('invoice_id', (int) $invoiceId);
        }

        $creditNoteId = $request->get('credit_note_id');
        if (is_numeric($creditNoteId)) {
            $query->where('credit_note_id', (int) $creditNoteId);
        }

        if ($category === 'ricezione') {
            $query->where('notification_data->Direzione', 'Acquisto')
                ->where('notification_data->Tipo', 'Ricezione');
        } elseif ($category === 'metadati') {
            $query->where('notification_data->Direzione', 'Vendita')
                ->where(function ($q) {
                    $q->where('notification_data->Tipo', 'MetaDati')
                        ->orWhere('notification_data->Tipo', 'Metadati');
                });
        }

        $notifications = $query->latest('received_at')->paginate($perPage);

        $collection = $notifications->getCollection();
        $this->enrichNotificationsForDisplay($collection ?? []);

        return view('notifications.index', [
            'notifications' => $notifications,
            'status' => $status,
            'search' => $search,
            'category' => $category,
            'perPage' => $perPage,
            'stats' => $stats,
        ]);
    }

    public function show(FatturapaNotification $notification): View
    {
        $notification->loadMissing(['invoice', 'receivedInvoice.supplier', 'purchaseMetadata', 'parentNotification']);
        $this->enrichNotificationsForDisplay([$notification]);

        $safeData = [];
        if (is_array($notification->notification_data)) {
            $safeData = $this->sanitizeNotificationDataForView($notification->notification_data);
        }

        $direction = data_get($notification->notification_data, 'Direzione')
            ?? data_get($notification->notification_data, 'Direction');
        $tipo = data_get($notification->notification_data, 'Tipo')
            ?? data_get($notification->notification_data, 'Type')
            ?? $notification->notification_type;
        $documentSummary = $notification->getAttribute('document_summary') ?? [];

        return view('notifications.show', compact('notification', 'safeData', 'direction', 'tipo', 'documentSummary'));
    }

    public function markProcessed(FatturapaNotification $notification): RedirectResponse
    {
        $notification->loadMissing(['invoice', 'purchaseMetadata']);
        $notification->markAsProcessed();

        if ($notification->purchaseMetadata && ($notification->purchaseMetadata->status ?? null) === 'pending') {
            $notification->purchaseMetadata->markAsProcessed();
        }

        $this->applyInvoiceStatusFromNotification($notification);

        return redirect()
            ->back()
            ->with('success', 'Notifica marcata come processata');
    }

    private function applyInvoiceStatusFromNotification(FatturapaNotification $notification): void
    {
        $invoice = $notification->invoice;
        $creditNote = $notification->creditNote;
        if (!$invoice && !$creditNote) {
            return;
        }

        $data = is_array($notification->notification_data) ? $notification->notification_data : [];
        $rowKey = (string) (data_get($data, 'RowKey') ?? '');
        $descr = (string) (data_get($data, 'Descrizione') ?? ($notification->description ?? ''));
        $descrLower = mb_strtolower($descr);

        // We only promote invoice status for the cases the UI cares about (delivery / rejection),
        // avoiding accidental downgrades.
        if ($rowKey !== '' && str_contains($rowKey, '_RC_')) {
            ($invoice ?: $creditNote)->update([
                'fatturapa_status' => 'notified',
                'fatturapa_notified_at' => $notification->received_at ?? now(),
            ]);
            return;
        }

        if ($descrLower !== '' && (str_contains($descrLower, 'accett') || str_contains($descrLower, 'ricevut'))) {
            ($invoice ?: $creditNote)->update([
                'fatturapa_status' => 'accepted',
                'fatturapa_accepted_at' => $notification->received_at ?? now(),
            ]);
            return;
        }

        if ($descrLower !== '' && str_contains($descrLower, 'scarto')) {
            $doc = $invoice ?: $creditNote;
            $doc->update([
                'fatturapa_status' => 'discarded',
                'fatturapa_error_message' => $descr !== '' ? $descr : ($doc->fatturapa_error_message ?? 'Documento scartato'),
            ]);
            return;
        }

        if ($descrLower !== '' && str_contains($descrLower, 'rifiut')) {
            $doc = $invoice ?: $creditNote;
            $doc->update([
                'fatturapa_status' => 'rejected',
                'fatturapa_error_message' => $descr !== '' ? $descr : ($doc->fatturapa_error_message ?? 'Documento rifiutato'),
            ]);
        }
    }

    private function enrichNotificationsForDisplay(iterable $notifications): void
    {
        $items = collect($notifications)
            ->filter(fn ($notification) => $notification instanceof FatturapaNotification)
            ->values();

        if ($items->isEmpty()) {
            return;
        }

        $this->resolveReceivedInvoiceLinks($items);
        $this->attachParsedDocumentSummaries($items);

        foreach ($items as $notification) {
            $notification->setAttribute('document_summary', $this->buildDocumentSummary($notification));
        }
    }

    private function resolveReceivedInvoiceLinks($notifications): void
    {
        $needsResolve = $notifications->filter(function ($notification) {
            if ($notification->receivedInvoice) {
                return false;
            }

            $data = is_array($notification->notification_data) ? $notification->notification_data : [];
            $dir = (string) ($data['Direzione'] ?? $data['Direction'] ?? '');
            $tipo = (string) ($data['Tipo'] ?? $data['Type'] ?? '');

            return $dir === 'Acquisto' && $tipo === 'Ricezione';
        });

        if ($needsResolve->isEmpty()) {
            return;
        }

        $extractFileNameFromRowKey = function (?string $rowKey): ?string {
            if (!$rowKey) {
                return null;
            }

            $parts = explode('-', $rowKey, 3);
            return $parts[2] ?? $rowKey;
        };

        $rowKeys = [];
        $names = [];
        $fileNames = [];

        foreach ($needsResolve as $notification) {
            $data = is_array($notification->notification_data) ? $notification->notification_data : [];
            $rowKey = $data['RowKey'] ?? null;
            $name = $data['Name'] ?? null;

            if (is_string($rowKey) && trim($rowKey) !== '') {
                $rowKeys[] = trim($rowKey);
                $fileName = $extractFileNameFromRowKey(trim($rowKey));
                if (is_string($fileName) && trim($fileName) !== '') {
                    $fileNames[] = trim($fileName);
                }
            }

            if (is_string($name) && trim($name) !== '') {
                $names[] = trim($name);
            }
        }

        $rowKeys = array_values(array_unique($rowKeys));
        $names = array_values(array_unique($names));
        $fileNames = array_values(array_unique($fileNames));

        if (empty($rowKeys) && empty($names) && empty($fileNames)) {
            return;
        }

        $receivedInvoices = ReceivedInvoice::query()
            ->with('supplier')
            ->when(!empty($rowKeys), fn ($q) => $q->orWhereIn('notification_id', $rowKeys))
            ->when(!empty($names), fn ($q) => $q->orWhereIn('fatturapa_key', $names))
            ->when(!empty($fileNames), fn ($q) => $q->orWhereIn('xml_file_name', $fileNames))
            ->get();

        $byRowKey = $receivedInvoices->keyBy('notification_id');
        $byKey = $receivedInvoices->keyBy('fatturapa_key');
        $byFile = $receivedInvoices->keyBy('xml_file_name');

        foreach ($needsResolve as $notification) {
            $data = is_array($notification->notification_data) ? $notification->notification_data : [];
            $rowKey = is_string(($data['RowKey'] ?? null)) ? trim((string) $data['RowKey']) : null;
            $name = is_string(($data['Name'] ?? null)) ? trim((string) $data['Name']) : null;
            $file = $extractFileNameFromRowKey($rowKey);

            $hit = null;
            if ($rowKey && $byRowKey->has($rowKey)) {
                $hit = $byRowKey->get($rowKey);
            } elseif ($name && $byKey->has($name)) {
                $hit = $byKey->get($name);
            } elseif ($file && $byFile->has($file)) {
                $hit = $byFile->get($file);
            }

            if (!$hit) {
                continue;
            }

            $notification->setRelation('receivedInvoice', $hit);
            if (empty($notification->received_invoice_id)) {
                $notification->received_invoice_id = $hit->id;
            }
        }
    }

    private function attachParsedDocumentSummaries($notifications): void
    {
        $parseTargets = $notifications->filter(function ($notification) {
            if ($notification->receivedInvoice) {
                return false;
            }

            $data = is_array($notification->notification_data) ? $notification->notification_data : [];
            $dir = (string) ($data['Direzione'] ?? $data['Direction'] ?? '');
            $tipo = (string) ($data['Tipo'] ?? $data['Type'] ?? '');

            return $dir === 'Acquisto'
                && $tipo === 'Ricezione'
                && !empty($notification->file_path);
        });

        if ($parseTargets->isEmpty()) {
            return;
        }

        $service = new PassiveInvoiceService();

        foreach ($parseTargets as $notification) {
            $path = (string) ($notification->file_path ?? '');
            if ($path === '' || !Storage::disk('local')->exists($path)) {
                continue;
            }

            $cacheKey = 'notifications:parsed_document:' . $notification->id . ':' . md5($path . '|' . ((string) ($notification->updated_at ?? '')));

            $summary = Cache::remember($cacheKey, now()->addHours(6), function () use ($path, $service) {
                $content = Storage::disk('local')->get($path);
                if (!is_string($content) || $content === '') {
                    return null;
                }

                return $service->extractInvoiceSummaryFromXmlContent($content);
            });

            if (is_array($summary) && !empty($summary['invoice_number'])) {
                $notification->setAttribute('parsed_document', $summary);
            }
        }
    }

    private function buildDocumentSummary(FatturapaNotification $notification): array
    {
        $data = is_array($notification->notification_data) ? $notification->notification_data : [];
        $direction = (string) ($data['Direzione'] ?? $data['Direction'] ?? '-');
        $type = (string) ($data['Tipo'] ?? $data['Type'] ?? ($notification->notification_type ?? '-'));
        $metadata = $notification->purchaseMetadata;
        $isPurchaseReceipt = ($direction === 'Acquisto' && $type === 'Ricezione');
        $typeLabel = ($isPurchaseReceipt && $metadata) ? 'Ricezione + Metadati' : $type;

        $receivedInvoice = $notification->receivedInvoice;
        $parsed = is_array($notification->getAttribute('parsed_document')) ? $notification->getAttribute('parsed_document') : null;

        $notificationSupplier = collect([
            data_get($data, 'Denominazione'),
            data_get($data, 'denominazione'),
            data_get($data, 'CedentePrestatore.DatiAnagrafici.Anagrafica.Denominazione'),
            data_get($data, 'CedentePrestatore.Anagrafica.Denominazione'),
            data_get($data, 'DatiMittente.Anagrafica.Denominazione'),
            data_get($data, 'supplier_name'),
        ])->first(fn ($value) => is_string($value) && trim($value) !== '');

        $notificationSupplierVat = collect([
            data_get($data, 'PartitaIVA'),
            data_get($data, 'partita_iva'),
            data_get($data, 'CedentePrestatore.DatiAnagrafici.IdFiscaleIVA.IdCodice'),
            data_get($data, 'DatiMittente.IdFiscaleIVA.IdCodice'),
            data_get($data, 'supplier_vat'),
        ])->first(fn ($value) => is_string($value) && trim($value) !== '');

        $supplierName = $receivedInvoice
            ? ($receivedInvoice->supplier_name ?: (optional($receivedInvoice->supplier)->company_name ?: '-'))
            : (data_get($parsed, 'supplier_name') ?: ($notificationSupplier ?: '-'));

        $supplierVat = $receivedInvoice
            ? ($receivedInvoice->supplier_vat ?: (optional($receivedInvoice->supplier)->vat_number ?: '-'))
            : (data_get($parsed, 'supplier_vat') ?: ($notificationSupplierVat ?: '-'));

        $invoiceNumber = $receivedInvoice
            ? ($receivedInvoice->invoice_number ?: ('#' . $receivedInvoice->id))
            : (data_get($parsed, 'invoice_number') ?: '-');

        $documentDate = $receivedInvoice
            ? $this->formatSummaryDate($receivedInvoice->invoice_date)
            : $this->formatSummaryDate(data_get($parsed, 'invoice_date'));

        $parsedTotal = data_get($parsed, 'total');
        $totalValue = $receivedInvoice
            ? (float) ($receivedInvoice->total ?? 0)
            : (is_numeric($parsedTotal) ? (float) $parsedTotal : null);

        $fileName = data_get($data, 'NomeFile')
            ?? data_get($data, 'nome_file')
            ?? $notification->file_name
            ?? data_get($data, 'Name')
            ?? '-';

        $sdiId = data_get($data, 'IdentificativoSdI')
            ?? data_get($data, 'IdentificativoSDI')
            ?? data_get($data, 'identificativo_sdi')
            ?? '-';

        $uri = data_get($data, 'URI');
        $hasUri = is_string($uri) && trim($uri) !== '';
        $hasFilePath = !empty($notification->file_path);
        $alreadyLinked = !empty($notification->received_invoice_id) || (bool) $receivedInvoice;
        $canImport = $isPurchaseReceipt && !$alreadyLinked;

        $hasSummary = $supplierName !== '-'
            && $invoiceNumber !== '-'
            && is_numeric($totalValue);

        return [
            'title' => $isPurchaseReceipt ? 'Documento Ricevuto' : ($notification->description ?: 'Notifica'),
            'direction' => $direction,
            'type' => $type,
            'type_label' => $typeLabel,
            'is_purchase_receipt' => $isPurchaseReceipt,
            'supplier_name' => $supplierName,
            'supplier_vat' => $supplierVat,
            'invoice_number' => $invoiceNumber,
            'invoice_date' => $documentDate,
            'total' => $totalValue,
            'total_label' => is_numeric($totalValue) ? ('€ ' . number_format((float) $totalValue, 2, ',', '.')) : '-',
            'file_name' => is_string($fileName) && trim($fileName) !== '' ? $fileName : '-',
            'sdi_id' => is_string($sdiId) && trim($sdiId) !== '' ? $sdiId : '-',
            'has_file_path' => $hasFilePath,
            'has_uri' => $hasUri,
            'already_linked' => $alreadyLinked,
            'can_import' => $canImport,
            'show_mark_processed' => ($notification->status ?? null) === 'pending' && !$canImport,
            'has_summary' => $hasSummary,
        ];
    }

    private function formatSummaryDate($value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('d/m/Y');
        }

        if (!is_string($value) || trim($value) === '') {
            return '-';
        }

        $timestamp = strtotime($value);

        return $timestamp ? date('d/m/Y', $timestamp) : '-';
    }

    public function downloadStoredFile(FatturapaNotification $notification)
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

    public function fetchFileFromPool(FatturapaNotification $notification): RedirectResponse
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

        $isP7m = (bool) preg_match('/\.p7m$/iu', $fileName);
        $xmlFileName = null;
        $xmlPath = null;
        if ($isP7m) {
            $xmlFileName = preg_replace('/\.p7m$/iu', '', $fileName) ?: ('pool_' . $notification->id);
            if (!preg_match('/\.xml$/iu', $xmlFileName)) {
                $xmlFileName .= '.xml';
            }
            $xmlFileName = $this->sanitizePoolFileName($xmlFileName);
            $xmlPath = 'fatturapa/pool/' . $xmlFileName;
        }

        try {
            if (!Storage::disk('local')->exists($path)) {
                $content = $this->service()->downloadFile($uri);

                if (!is_string($content) || $content === '') {
                    return redirect()
                        ->back()
                        ->with('error', 'Download fallito (file vuoto o non disponibile)');
                }

                Storage::disk('local')->put($path, $content);
            }

            // If downloaded file is a .p7m, try to extract the inner XML and store it as .xml.
            if ($isP7m && is_string($xmlPath) && is_string($xmlFileName)) {
                if (Storage::disk('local')->exists($xmlPath)) {
                    $notification->update([
                        'file_path' => $xmlPath,
                        'file_name' => $xmlFileName,
                    ]);

                    return redirect()
                        ->back()
                        ->with('success', 'File già convertito in XML: ' . $xmlFileName);
                }

                $converted = $this->tryConvertStoredP7mToXml($path, $xmlPath);
                if ($converted) {
                    $notification->update([
                        'file_path' => $xmlPath,
                        'file_name' => $xmlFileName,
                    ]);

                    return redirect()
                        ->back()
                        ->with('success', 'File scaricato e convertito in XML: ' . $xmlFileName);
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
                'fatturapa_notification_id' => $notification->fatturapa_notification_id,
                'uri' => $this->sanitizeNotificationDataForView(['URI' => $uri])['URI'] ?? '***',
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore download: ' . $e->getMessage());
        }
    }

    private function tryConvertStoredP7mToXml(string $p7mStoragePath, string $xmlStoragePath): bool
    {
        if (!Storage::disk('local')->exists($p7mStoragePath)) {
            return false;
        }

        Storage::disk('local')->makeDirectory('tmp');

        $inputFull = Storage::disk('local')->path($p7mStoragePath);
        $tmpRel = 'tmp/pool_extract_' . uniqid('', true) . '.xml';
        $outputFull = Storage::disk('local')->path($tmpRel);

        // Explicit command list (array-args) to avoid shell parsing.
        $runs = [
            ['openssl', 'cms', '-verify', '-inform', 'DER', '-in', $inputFull, '-noverify', '-out', $outputFull],
            ['openssl', 'smime', '-verify', '-inform', 'DER', '-in', $inputFull, '-noverify', '-out', $outputFull],
            ['openssl', 'cms', '-verify', '-inform', 'PEM', '-in', $inputFull, '-noverify', '-out', $outputFull],
            ['openssl', 'smime', '-verify', '-inform', 'PEM', '-in', $inputFull, '-noverify', '-out', $outputFull],
        ];

        $xmlContent = null;

        foreach ($runs as $args) {
            try {
                @unlink($outputFull);
                $p = new Process($args);
                $p->setTimeout(25);
                $p->run();

                if (!$p->isSuccessful()) {
                    continue;
                }

                if (!is_file($outputFull) || filesize($outputFull) <= 0) {
                    continue;
                }

                $out = file_get_contents($outputFull);
                if (!is_string($out) || trim($out) === '') {
                    continue;
                }

                $trim = ltrim($out);
                if (!str_starts_with($trim, '<') && !str_starts_with($trim, '<?xml')) {
                    continue;
                }
                if (!str_contains($out, 'FatturaElettronica')) {
                    continue;
                }

                $xmlContent = $out;
                break;
            } catch (\Throwable) {
                continue;
            }
        }

        Storage::disk('local')->delete($tmpRel);

        if (!is_string($xmlContent) || trim($xmlContent) === '') {
            return false;
        }

        Storage::disk('local')->put($xmlStoragePath, $xmlContent);
        return true;
    }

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
