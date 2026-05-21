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
            ->with(['invoice', 'creditNote', 'receivedInvoice', 'purchaseMetadata'])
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

        // Best-effort: for passive purchase receipts, try to resolve a ReceivedInvoice even when
        // received_invoice_id wasn't linked yet (e.g. older rows). This avoids showing empty
        // supplier/number/total in the list when the invoice already exists.
        $collection = $notifications->getCollection();
        if ($collection && $collection->isNotEmpty()) {
            $needsResolve = $collection->filter(function ($n) {
                if ($n->receivedInvoice) {
                    return false;
                }

                $data = is_array($n->notification_data) ? $n->notification_data : [];
                $dir = (string) ($data['Direzione'] ?? $data['Direction'] ?? '');
                $tipo = (string) ($data['Tipo'] ?? $data['Type'] ?? '');

                return $dir === 'Acquisto' && $tipo === 'Ricezione';
            });

            if ($needsResolve->isNotEmpty()) {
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

                foreach ($needsResolve as $n) {
                    $data = is_array($n->notification_data) ? $n->notification_data : [];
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

                if (!empty($rowKeys) || !empty($names) || !empty($fileNames)) {
                    $receivedInvoices = ReceivedInvoice::query()
                        ->when(!empty($rowKeys), fn ($q) => $q->orWhereIn('notification_id', $rowKeys))
                        ->when(!empty($names), fn ($q) => $q->orWhereIn('fatturapa_key', $names))
                        ->when(!empty($fileNames), fn ($q) => $q->orWhereIn('xml_file_name', $fileNames))
                        ->get();

                    $byRowKey = $receivedInvoices->keyBy('notification_id');
                    $byKey = $receivedInvoices->keyBy('fatturapa_key');
                    $byFile = $receivedInvoices->keyBy('xml_file_name');

                    foreach ($needsResolve as $n) {
                        $data = is_array($n->notification_data) ? $n->notification_data : [];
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

                        if ($hit) {
                            $n->setRelation('receivedInvoice', $hit);
                            if (empty($n->received_invoice_id)) {
                                $n->received_invoice_id = $hit->id;
                            }
                        }
                    }
                }
            }
        }

        // Fallback: if we have a stored XML file for the notification (downloaded from Pool URI)
        // but no ReceivedInvoice link yet, parse the file to show basic document details.
        if ($collection && $collection->isNotEmpty()) {
            $service = new PassiveInvoiceService();

            $parseTargets = $collection->filter(function ($n) {
                if ($n->receivedInvoice) {
                    return false;
                }

                $data = is_array($n->notification_data) ? $n->notification_data : [];
                $dir = (string) ($data['Direzione'] ?? $data['Direction'] ?? '');
                $tipo = (string) ($data['Tipo'] ?? $data['Type'] ?? '');

                return $dir === 'Acquisto'
                    && $tipo === 'Ricezione'
                    && !empty($n->file_path);
            });

            foreach ($parseTargets as $n) {
                $path = (string) ($n->file_path ?? '');
                if ($path === '' || !Storage::disk('local')->exists($path)) {
                    continue;
                }

                $cacheKey = 'notifications:parsed_document:' . $n->id . ':' . md5($path . '|' . ((string) ($n->updated_at ?? '')));

                $summary = Cache::remember($cacheKey, now()->addHours(6), function () use ($path, $service) {
                    $content = Storage::disk('local')->get($path);
                    if (!is_string($content) || $content === '') {
                        return null;
                    }

                    return $service->extractInvoiceSummaryFromXmlContent($content);
                });

                if (is_array($summary) && !empty($summary['invoice_number'])) {
                    $n->setAttribute('parsed_document', $summary);
                }
            }
        }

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
        $notification->loadMissing(['invoice', 'receivedInvoice', 'purchaseMetadata', 'parentNotification']);

        $safeData = [];
        if (is_array($notification->notification_data)) {
            $safeData = $this->sanitizeNotificationDataForView($notification->notification_data);
        }

        $direction = data_get($notification->notification_data, 'Direzione')
            ?? data_get($notification->notification_data, 'Direction');
        $tipo = data_get($notification->notification_data, 'Tipo')
            ?? data_get($notification->notification_data, 'Type')
            ?? $notification->notification_type;

        return view('notifications.show', compact('notification', 'safeData', 'direction', 'tipo'));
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
