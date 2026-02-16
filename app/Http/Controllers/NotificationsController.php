<?php

namespace App\Http\Controllers;

use App\Models\FatturapaNotification;
use App\Models\CreditNote;
use App\Services\FatturapaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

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
                        ->orWhere('notification_type', 'like', "%{$needle}%");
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

        if ($descrLower !== '' && (str_contains($descrLower, 'scarto') || str_contains($descrLower, 'rifiut'))) {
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
