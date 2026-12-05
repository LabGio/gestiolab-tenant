<?php

namespace App\Http\Controllers;

use App\Mail\WorkOrderTimeEntryPdfMail;
use App\Models\WorkOrder;
use App\Models\WorkOrderSignature;
use App\Models\WorkOrderTimeEntry;
use App\Models\Worker;
use App\Services\CompanyService;
use App\Services\SubscriptionHourService;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WorkerPortalWorkOrderController extends Controller
{
    public function __construct(private readonly CompanyService $companyService)
    {
        $this->middleware('auth:worker');
    }

    public function index()
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        $workOrders = WorkOrder::query()
            ->with(['workOrderable', 'team'])
            ->where(function ($q) use ($worker) {
                $q->whereHas('workers', fn ($qw) => $qw->where('workers.id', $worker->id))
                  ->orWhere(function ($qt) use ($worker) {
                      $qt->whereNotNull('team_id')
                         ->whereHas('team.workers', fn ($qtw) => $qtw->where('workers.id', $worker->id));
                  });
            })
            ->orderByDesc('id')
            ->paginate(20);

        $workOrders->getCollection()->loadMorph('workOrderable', [
            \App\Models\Ddt::class => ['customer'],
            \App\Models\Ticket::class => ['customer'],
        ]);

        return view('wo.work_orders.index', compact('workOrders', 'worker'));
    }

    public function show(WorkOrder $workOrder)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        $workOrder->load(['workOrderable', 'team', 'workers', 'ddts', 'timeEntries' => function ($q) use ($worker) {
            $q->where('worker_id', $worker->id)->orderByDesc('started_at');
        }, 'signature', 'closedBy', 'reopenedBy']);
        $workOrder->loadMorph('workOrderable', [
            \App\Models\Ddt::class => ['customer'],
            \App\Models\Ticket::class => ['customer'],
        ]);

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        $totalMinutes = (int) $workOrder->timeEntries()->sum('minutes');

        return view('wo.work_orders.show', compact('workOrder', 'worker', 'totalMinutes'));
    }

    public function pdf(WorkOrder $workOrder)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        $workOrder->load([
            'workOrderable',
            'team',
            'workers',
            'timeEntries' => function ($query) use ($worker) {
                $query->where('worker_id', $worker->id)->orderBy('started_at');
            },
            'timeEntries.worker',
            'signature',
            'closedBy',
            'reopenedBy',
        ]);
        $workOrder->loadMorph('workOrderable', [
            \App\Models\Ddt::class => ['customer'],
            \App\Models\Ticket::class => ['customer'],
        ]);

        $totalMinutes = (int) $workOrder->timeEntries->sum('minutes');
        $companyData = $this->companyService->getCompanyDataForPdf();

        return PDF::loadView('wo.work_orders.pdf', compact('workOrder', 'worker', 'totalMinutes', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait')
            ->stream('workorder_' . $workOrder->id . '.pdf');
    }

    public function timeEntryPdf(WorkOrder $workOrder, WorkOrderTimeEntry $timeEntry)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);
        $this->authorizeTimeEntry($workOrder, $timeEntry, $worker);

        $workOrder->load(['workOrderable', 'team', 'signature']);
        $workOrder->loadMorph('workOrderable', [
            \App\Models\Ddt::class => ['customer'],
            \App\Models\Ticket::class => ['customer'],
        ]);
        $timeEntry->loadMissing('worker');

        $companyData = $this->companyService->getCompanyDataForPdf();

        return PDF::loadView('wo.work_orders.time_entry_pdf', compact('workOrder', 'timeEntry', 'worker', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait')
            ->stream('workorder_' . $workOrder->id . '_registrazione_' . $timeEntry->id . '.pdf');
    }

    public function sendTimeEntryPdfEmail(WorkOrder $workOrder, WorkOrderTimeEntry $timeEntry): RedirectResponse
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);
        $this->authorizeTimeEntry($workOrder, $timeEntry, $worker);

        $workOrder->load(['workOrderable', 'team', 'signature']);
        $workOrder->loadMorph('workOrderable', [
            \App\Models\Ddt::class => ['customer'],
            \App\Models\Ticket::class => ['customer'],
        ]);
        $timeEntry->loadMissing('worker');

        $email = trim((string) ($workOrder->workOrderable?->customer?->email ?? ''));
        if ($email === '') {
            return redirect()
                ->route('wo.work-orders.show', $workOrder)
                ->with('error', 'Impossibile inviare: il cliente non ha un indirizzo email.');
        }

        $companyData = $this->companyService->getCompanyDataForPdf();
        $filename = 'workorder_' . $workOrder->id . '_registrazione_' . $timeEntry->id . '.pdf';

        $pdf = PDF::loadView('wo.work_orders.time_entry_pdf', compact('workOrder', 'timeEntry', 'worker', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait');

        try {
            $pdfContent = $pdf->output();

            Mail::to($email)->send(new WorkOrderTimeEntryPdfMail(
                workOrder: $workOrder,
                timeEntry: $timeEntry,
                pdfContent: $pdfContent,
                filename: $filename,
            ));
        } catch (\Throwable $e) {
            Log::warning('Impossibile inviare la registrazione WorkOrder via email', [
                'work_order_id' => $workOrder->id,
                'time_entry_id' => $timeEntry->id,
                'error' => class_basename($e),
            ]);

            return redirect()
                ->route('wo.work-orders.show', $workOrder)
                ->with('error', 'Invio email non riuscito. Controlla la configurazione mail e riprova.');
        }

        return redirect()
            ->route('wo.work-orders.show', $workOrder)
            ->with('success', 'Registrazione inviata via email a ' . $email . '.');
    }

    public function storeTime(Request $request, WorkOrder $workOrder, SubscriptionHourService $subscriptionHourService)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        if ($response = $this->lockedWorkOrderResponse($workOrder)) {
            return $response;
        }

        $data = $this->validateTimeEntryRequest($request);
        $entryPayload = $this->buildTimeEntryPayload($data);

        try {
            DB::transaction(function () use ($workOrder, $worker, $subscriptionHourService, $entryPayload) {
                $entry = WorkOrderTimeEntry::create([
                    'work_order_id' => $workOrder->id,
                    'worker_id' => $worker->id,
                    'started_at' => $entryPayload['started_at'],
                    'ended_at' => $entryPayload['ended_at'],
                    'minutes' => $entryPayload['minutes'],
                    'note' => $entryPayload['note'],
                ]);

                $this->refreshWorkOrderStartedAt($workOrder);

                if ($workOrder->status === WorkOrder::STATUS_OPEN) {
                    $workOrder->forceFill(['status' => WorkOrder::STATUS_IN_PROGRESS])->saveQuietly();
                }

                if ($workOrder->workOrderable instanceof \App\Models\Ticket) {
                    $subscriptionHourService->syncWorkOrderTimeEntry($workOrder, $entry);
                }

                $this->logTimeEntryAction('workorder.time_entry.created', $workOrder, $entry, $worker, [
                    'changes' => [
                        'started_at' => ['old' => null, 'new' => optional($entry->started_at)->toIso8601String()],
                        'ended_at' => ['old' => null, 'new' => optional($entry->ended_at)->toIso8601String()],
                        'minutes' => ['old' => null, 'new' => $entry->minutes],
                        'note' => ['old' => null, 'new' => $entry->note],
                    ],
                ]);
            });
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('wo.work-orders.show', $workOrder)
            ->with('success', 'Tempo registrato correttamente.')
            ->with('clear_time_draft', true);
    }

    public function updateTime(Request $request, WorkOrder $workOrder, WorkOrderTimeEntry $timeEntry, SubscriptionHourService $subscriptionHourService): RedirectResponse
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);
        $this->authorizeTimeEntry($workOrder, $timeEntry, $worker);

        if ($response = $this->lockedWorkOrderResponse($workOrder)) {
            return $response;
        }

        $data = $this->validateTimeEntryRequest($request, [
            'edit_entry_id' => ['required', 'integer'],
        ]);
        $entryPayload = $this->buildTimeEntryPayload($data);
        $before = [
            'started_at' => optional($timeEntry->started_at)->toIso8601String(),
            'ended_at' => optional($timeEntry->ended_at)->toIso8601String(),
            'minutes' => $timeEntry->minutes,
            'note' => $timeEntry->note,
        ];

        try {
            DB::transaction(function () use ($workOrder, $worker, $timeEntry, $entryPayload, $subscriptionHourService, $before) {
                if ($workOrder->workOrderable instanceof \App\Models\Ticket) {
                    $subscriptionHourService->releaseWorkOrderTimeEntry($workOrder->workOrderable, $timeEntry);
                }

                $timeEntry->forceFill($entryPayload)->save();
                $this->refreshWorkOrderStartedAt($workOrder);

                if ($workOrder->workOrderable instanceof \App\Models\Ticket) {
                    $subscriptionHourService->allocateWorkOrderTimeEntry($workOrder->workOrderable, $timeEntry);
                }

                $this->logTimeEntryAction('workorder.time_entry.updated', $workOrder, $timeEntry, $worker, [
                    'changes' => [
                        'started_at' => ['old' => $before['started_at'], 'new' => optional($timeEntry->started_at)->toIso8601String()],
                        'ended_at' => ['old' => $before['ended_at'], 'new' => optional($timeEntry->ended_at)->toIso8601String()],
                        'minutes' => ['old' => $before['minutes'], 'new' => $timeEntry->minutes],
                        'note' => ['old' => $before['note'], 'new' => $timeEntry->note],
                    ],
                ]);
            });
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('wo.work-orders.show', $workOrder)
            ->with('success', 'Registrazione aggiornata correttamente.');
    }

    public function destroyTime(WorkOrder $workOrder, WorkOrderTimeEntry $timeEntry, SubscriptionHourService $subscriptionHourService): RedirectResponse
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);
        $this->authorizeTimeEntry($workOrder, $timeEntry, $worker);

        if ($response = $this->lockedWorkOrderResponse($workOrder)) {
            return $response;
        }

        $before = [
            'started_at' => optional($timeEntry->started_at)->toIso8601String(),
            'ended_at' => optional($timeEntry->ended_at)->toIso8601String(),
            'minutes' => $timeEntry->minutes,
            'note' => $timeEntry->note,
            'included_minutes' => $timeEntry->included_minutes,
            'extra_minutes' => $timeEntry->extra_minutes,
            'deferred_minutes' => $timeEntry->deferred_minutes,
        ];

        try {
            DB::transaction(function () use ($workOrder, $worker, $timeEntry, $subscriptionHourService, $before) {
                if ($workOrder->workOrderable instanceof \App\Models\Ticket) {
                    $subscriptionHourService->releaseWorkOrderTimeEntry($workOrder->workOrderable, $timeEntry);
                }

                $timeEntry->delete();
                $this->refreshWorkOrderStartedAt($workOrder);

                if ($workOrder->workOrderable instanceof \App\Models\Ticket) {
                    $workOrder->workOrderable->recalculateWorkedMinutes();
                }

                $this->logTimeEntryAction('workorder.time_entry.deleted', $workOrder, $timeEntry, $worker, [
                    'before' => $before,
                    'deleted_at' => optional($timeEntry->deleted_at)->toIso8601String(),
                ]);
            });
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('wo.work-orders.show', $workOrder)
            ->with('success', 'Registrazione eliminata.');
    }

    public function updateStatus(Request $request, WorkOrder $workOrder)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        if ($response = $this->lockedWorkOrderResponse($workOrder)) {
            return $response;
        }

        $data = $request->validate([
            'status' => 'required|string|in:' . implode(',', WorkOrder::WORKER_MANAGEABLE_STATUSES),
        ]);

        $updates = [
            'status' => $data['status'],
        ];

        if ($data['status'] === WorkOrder::STATUS_COMPLETED) {
            $updates['completed_at'] = $workOrder->completed_at ?: now();
        } elseif ($workOrder->status === WorkOrder::STATUS_COMPLETED) {
            $updates['completed_at'] = null;
        }

        if ($data['status'] === WorkOrder::STATUS_IN_PROGRESS && empty($workOrder->started_at)) {
            $updates['started_at'] = now();
        }

        $workOrder->update($updates);

        return redirect()->route('wo.work-orders.show', $workOrder)->with('success', 'Stato WorkOrder aggiornato.');
    }

    public function reopen(WorkOrder $workOrder): RedirectResponse
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        if (!$workOrder->canBeReopened()) {
            return redirect()
                ->route('wo.work-orders.show', $workOrder)
                ->with('error', 'La WorkOrder non e in stato chiuso.');
        }

        $workOrder->loadMissing('signature', 'closedBy', 'reopenedBy');
        $workOrder->reopenByActor($worker);
        $this->logWorkflowAction('workorder.reopened_by_worker', $workOrder, $worker, [
            'status' => $workOrder->status,
            'reopened_at' => optional($workOrder->reopened_at)->toIso8601String(),
        ]);

        return redirect()
            ->route('wo.work-orders.show', $workOrder)
            ->with('success', 'WorkOrder riaperta. Ora puoi aggiornarla di nuovo.');
    }

    public function signatureForm(WorkOrder $workOrder)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        $workOrder->load(['workOrderable', 'signature']);
        $workOrder->loadMorph('workOrderable', [
            \App\Models\Ddt::class => ['customer'],
            \App\Models\Ticket::class => ['customer'],
        ]);
        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        if ($workOrder->isClosed()) {
            return redirect()
                ->route('wo.work-orders.show', $workOrder)
                ->with('error', 'La WorkOrder e chiusa. Riaprila se devi correggere ore o firma.');
        }

        return view('wo.work_orders.signature', compact('workOrder', 'worker'));
    }

    public function storeSignature(Request $request, WorkOrder $workOrder)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        if ($response = $this->lockedWorkOrderResponse($workOrder)) {
            return $response;
        }

        $data = $request->validate([
            'signed_by_name' => 'required|string|max:255',
            'signature_data' => 'required|string',
        ]);

        $dataUrl = $data['signature_data'];
        if (!str_starts_with($dataUrl, 'data:image/png;base64,')) {
            return back()->withErrors(['signature_data' => 'Firma non valida (atteso PNG).']);
        }

        $base64 = substr($dataUrl, strlen('data:image/png;base64,'));
        $binary = base64_decode($base64, true);
        if ($binary === false) {
            return back()->withErrors(['signature_data' => 'Firma non valida (base64).']);
        }

        $signature = $workOrder->signature;
        $oldPath = $signature?->signature_path;
        if ($oldPath) {
            \App\Services\TenantSignatureStorage::workOrder($workOrder, $oldPath);
        }
        $fileName = 'wo_' . $workOrder->id . '_' . now()->format('Ymd_His') . '_' . Str::random(8) . '.png';
        $path = 'tenant-' . $workOrder->tenant_id . '/workorder/' . $fileName;

        \App\Services\TenantPrivateStorage::assertNoSymlinks('signatures', $path);
        Storage::disk('signatures')->put($path, $binary);

        $payload = [
            'signed_by_name' => $data['signed_by_name'],
            'signed_at' => now(),
            'signature_path' => $path,
            'signature_mime' => 'image/png',
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ];

        $saved = false;
        try {
            if ($signature) {
                $saved = $signature->update($payload);
            } else {
                $saved = $workOrder->signature()->create($payload)->exists;
            }
            if (! $saved) {
                throw new \RuntimeException('Impossibile salvare la firma della WorkOrder.');
            }
        } finally {
            if (! $saved) {
                \App\Services\TenantPrivateStorage::assertNoSymlinks('signatures', $path);
                Storage::disk('signatures')->delete($path);
            }
        }
        if ($oldPath) {
            \App\Services\TenantPrivateStorage::assertNoSymlinks('signatures', $oldPath);
            Storage::disk('signatures')->delete(ltrim($oldPath, '/'));
        }

        if ($workOrder->status !== WorkOrder::STATUS_SIGNED) {
            $workOrder->forceFill(['status' => WorkOrder::STATUS_SIGNED])->saveQuietly();
        }

        if (empty($workOrder->completed_at)) {
            $workOrder->forceFill(['completed_at' => now()])->saveQuietly();
        }

        return redirect()->route('wo.work-orders.show', $workOrder)->with('success', 'Firma salvata.');
    }

    public function showSignatureImage(WorkOrder $workOrder)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        $workOrder->loadMissing('signature');

        $path = $workOrder->signature?->signature_path;

        abort_if(empty($path), 404);

        $relativePath = \App\Services\TenantSignatureStorage::workOrder($workOrder, $path);
        $disk = Storage::disk('signatures');

        abort_unless($disk->exists($relativePath), 404);

        return response()->file($disk->path($relativePath), [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function validateTimeEntryRequest(Request $request, array $extraRules = []): array
    {
        return $request->validate(array_merge([
            'started_at' => [
                'required',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($this->parseStartedAtValue($value) === null) {
                        $fail('Il campo ' . $attribute . ' deve contenere una data e ora valide.');
                    }
                },
            ],
            'duration_hours' => ['required', 'numeric', 'min:0.5', 'multiple_of:0.5'],
            'note' => ['nullable', 'string', 'max:5000'],
        ], $extraRules));
    }

    private function buildTimeEntryPayload(array $data): array
    {
        $startedAt = $this->parseStartedAtValue($data['started_at']);
        $minutes = (int) round(((float) $data['duration_hours']) * 60);
        $endedAt = (clone $startedAt)->addMinutes($minutes);

        return [
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'minutes' => $minutes,
            'note' => filled($data['note'] ?? null) ? trim((string) $data['note']) : null,
        ];
    }

    private function parseStartedAtValue(mixed $value): ?Carbon
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        foreach (['Y-m-d H:i', 'Y-m-d\TH:i'] as $format) {
            try {
                return Carbon::createFromFormat($format, trim($value), config('app.timezone'));
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    private function authorizeTimeEntry(WorkOrder $workOrder, WorkOrderTimeEntry $timeEntry, Worker $worker): void
    {
        abort_unless((int) $timeEntry->work_order_id === (int) $workOrder->id, 404);
        abort_unless($timeEntry->isOwnedByWorker($worker), 403);
    }

    private function refreshWorkOrderStartedAt(WorkOrder $workOrder): void
    {
        $workOrder->forceFill([
            'started_at' => $workOrder->timeEntries()->min('started_at') ?: null,
        ])->saveQuietly();
    }

    private function lockedWorkOrderResponse(WorkOrder $workOrder): ?RedirectResponse
    {
        if (!$workOrder->isClosed()) {
            return null;
        }

        return redirect()
            ->route('wo.work-orders.show', $workOrder)
            ->with('error', 'La WorkOrder e chiusa. Puoi solo consultarla o riaprirla se e stata chiusa per errore.');
    }

    private function logWorkflowAction(string $message, WorkOrder $workOrder, Worker $actor, array $data = []): void
    {
        Log::channel(config('audit.channel', 'audit'))->info($message, [
            'actor' => [
                'type' => $actor::class,
                'id' => (string) $actor->getKey(),
                'email' => $actor->email,
                'name' => $actor->name,
            ],
            'model' => [
                'type' => WorkOrder::class,
                'id' => (string) $workOrder->id,
            ],
            'request' => [
                'ip' => request()->ip(),
                'method' => request()->method(),
                'url' => request()->route()?->uri() ?? '[unmatched]',
                'user_agent' => request()->userAgent(),
                'request_id' => request()->headers->get('X-Request-Id'),
            ],
            'data' => array_merge([
                'work_order_status' => $workOrder->status,
                'work_order_context_type' => $workOrder->work_orderable_type,
                'work_order_context_id' => $workOrder->work_orderable_id,
            ], $data),
        ]);
    }

    private function logTimeEntryAction(string $message, WorkOrder $workOrder, WorkOrderTimeEntry $timeEntry, Worker $actor, array $data = []): void
    {
        Log::channel(config('audit.channel', 'audit'))->warning($message, [
            'actor' => [
                'type' => $actor::class,
                'id' => (string) $actor->getKey(),
                'email' => $actor->email,
                'name' => $actor->name,
            ],
            'model' => [
                'type' => WorkOrderTimeEntry::class,
                'id' => (string) $timeEntry->getKey(),
            ],
            'request' => [
                'ip' => request()->ip(),
                'method' => request()->method(),
                'url' => request()->route()?->uri() ?? '[unmatched]',
                'user_agent' => request()->userAgent(),
                'request_id' => request()->headers->get('X-Request-Id'),
            ],
            'data' => array_merge([
                'work_order_id' => (string) $workOrder->id,
                'worker_id' => (string) $actor->getKey(),
                'entry' => [
                    'started_at' => optional($timeEntry->started_at)->toIso8601String(),
                    'ended_at' => optional($timeEntry->ended_at)->toIso8601String(),
                    'minutes' => $timeEntry->minutes,
                    'included_minutes' => $timeEntry->included_minutes,
                    'extra_minutes' => $timeEntry->extra_minutes,
                    'deferred_minutes' => $timeEntry->deferred_minutes,
                    'note' => $timeEntry->note,
                    'deleted_at' => optional($timeEntry->deleted_at)->toIso8601String(),
                ],
            ], $data),
        ]);
    }
}
