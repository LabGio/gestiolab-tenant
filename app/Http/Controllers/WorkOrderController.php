<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Ddt;
use App\Models\Ticket;
use App\Models\WorkOrder;
use App\Models\WorkOrderTimeEntry;
use App\Models\WorkTeam;
use App\Models\Worker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Illuminate\Validation\Rule;

class WorkOrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request): View
    {
        $perPage = (int) $request->integer('per_page', 10);
        if (!in_array($perPage, [5, 10, 25, 50], true)) {
            $perPage = 10;
        }

        $sort = (string) $request->input('sort', 'id');
        $direction = $request->input('direction') === 'asc' ? 'asc' : 'desc';
        $allowedSorts = ['id', 'status', 'scheduled_at', 'started_at', 'completed_at', 'created_at'];

        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'id';
        }

        $sourceType = (string) $request->input('source_type', '');
        $search = trim((string) $request->input('search', ''));

        $workOrders = WorkOrder::query()
            ->with(['workOrderable', 'team'])
            ->withCount('workers')
            ->withSum('timeEntries', 'minutes')
            ->when($sourceType === 'ticket', function (Builder $query) {
                $query->where('work_orderable_type', Ticket::class);
            })
            ->when($sourceType === 'ddt', function (Builder $query) {
                $query->where('work_orderable_type', Ddt::class);
            })
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = '%' . $search . '%';

                $query->where(function (Builder $inner) use ($like) {
                    $inner->where('id', 'like', $like)
                        ->orWhere('status', 'like', $like)
                        ->orWhere('job_description', 'like', $like)
                        ->orWhere('internal_notes', 'like', $like)
                        ->orWhere('customer_notes', 'like', $like)
                        ->orWhereHasMorph('workOrderable', [Ticket::class], function (Builder $morph) use ($like) {
                            $morph->where('id', 'like', $like)
                                ->orWhere('title', 'like', $like)
                                ->orWhere('description', 'like', $like)
                                ->orWhereHas('customer', function (Builder $customer) use ($like) {
                                    $customer->where('company_name', 'like', $like)
                                        ->orWhere('customer_code', 'like', $like);
                                });
                        })
                        ->orWhereHasMorph('workOrderable', [Ddt::class], function (Builder $morph) use ($like) {
                            $morph->where('id', 'like', $like)
                                ->orWhere('ddt_number', 'like', $like)
                                ->orWhere('notes', 'like', $like)
                                ->orWhereHas('customer', function (Builder $customer) use ($like) {
                                    $customer->where('company_name', 'like', $like)
                                        ->orWhere('customer_code', 'like', $like);
                                });
                        });
                });
            })
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        $workOrders->getCollection()->loadMorph('workOrderable', [
            Ticket::class => ['customer'],
            Ddt::class => ['customer'],
        ]);

        return view('work_orders.index', compact('workOrders', 'sourceType'));
    }

    public function editDdt(Ddt $ddt): View
    {
        $ddt->load(['customer', 'workOrder.team', 'workOrder.workers', 'workOrder.timeEntries.worker', 'workOrder.signature']);

        return $this->renderEditor(
            owner: $ddt,
            workOrder: $this->resolveWorkOrder($ddt),
            ownerTypeLabel: 'DDT',
            ownerReference: $ddt->ddt_number ?: ('#' . $ddt->id),
            ownerTitle: null,
            ownerCustomerName: $ddt->customer?->company_name,
            backUrl: route('ddts.show', $ddt),
            updateUrl: route('ddts.work-order.update', $ddt),
            backLabel: 'Torna al DDT',
            showBillingColumns: false,
        );
    }

    public function updateDdt(Request $request, Ddt $ddt): RedirectResponse
    {
        $workOrder = $this->resolveWorkOrder($ddt);

        if ($workOrder->isClosed()) {
            return redirect()
                ->route('ddts.work-order.edit', $ddt)
                ->with('error', 'La WorkOrder e chiusa. Puoi solo riaprirla per correggerla.');
        }

        $this->saveWorkOrder($request, $workOrder);

        return redirect()->route('ddts.work-order.edit', $ddt)->with('success', 'WorkOrder aggiornata.');
    }

    public function editTicket(Ticket $ticket): View
    {
        $ticket->load(['customer', 'subscription.subscription', 'workOrder.team', 'workOrder.workers', 'workOrder.timeEntries.worker', 'workOrder.signature']);

        return $this->renderEditor(
            owner: $ticket,
            workOrder: $this->resolveWorkOrder($ticket, [
                'job_description' => $ticket->description ?: $ticket->title,
            ]),
            ownerTypeLabel: 'Ticket',
            ownerReference: '#' . $ticket->id,
            ownerTitle: $ticket->title,
            ownerCustomerName: $ticket->customer?->company_name,
            backUrl: route('tickets.show', $ticket),
            updateUrl: route('tickets.work-order.update', $ticket),
            backLabel: 'Torna al ticket',
            showBillingColumns: true,
        );
    }

    public function updateTicket(Request $request, Ticket $ticket): RedirectResponse
    {
        $workOrder = $this->resolveWorkOrder($ticket, [
            'job_description' => $ticket->description ?: $ticket->title,
        ]);

        if ($workOrder->isClosed()) {
            return redirect()
                ->route('tickets.work-order.edit', $ticket)
                ->with('error', 'La WorkOrder e chiusa. Puoi solo riaprirla per correggerla.');
        }

        $this->saveWorkOrder($request, $workOrder);

        return redirect()->route('tickets.work-order.edit', $ticket)->with('success', 'WorkOrder aggiornata.');
    }

    public function close(WorkOrder $workOrder): RedirectResponse
    {
        $workOrder->loadMissing('workOrderable', 'signature', 'closedBy', 'reopenedBy');
        $actor = request()->user();

        if (!$workOrder->canBeClosed()) {
            return redirect()
                ->to($this->editorUrlFor($workOrder))
                ->with('error', 'Puoi chiudere una WorkOrder solo dopo la firma cliente.');
        }

        $workOrder->closeByActor($actor);
        $this->logWorkflowAction('workorder.closed', $workOrder, $actor, [
            'status' => $workOrder->status,
            'closed_at' => optional($workOrder->closed_at)->toIso8601String(),
        ]);

        return redirect()
            ->to($this->editorUrlFor($workOrder))
            ->with('success', 'WorkOrder chiusa. Resta consultabile ma non modificabile finche non viene riaperta.');
    }

    public function reopen(WorkOrder $workOrder): RedirectResponse
    {
        $workOrder->loadMissing('workOrderable', 'signature', 'closedBy', 'reopenedBy');
        $actor = request()->user();

        if (!$workOrder->canBeReopened()) {
            return redirect()
                ->to($this->editorUrlFor($workOrder))
                ->with('error', 'La WorkOrder non e in stato chiuso.');
        }

        $workOrder->reopenByActor($actor);
        $this->logWorkflowAction('workorder.reopened', $workOrder, $actor, [
            'status' => $workOrder->status,
            'reopened_at' => optional($workOrder->reopened_at)->toIso8601String(),
        ]);

        return redirect()
            ->to($this->editorUrlFor($workOrder))
            ->with('success', 'WorkOrder riaperta. Ora puo essere aggiornata di nuovo.');
    }

    public function showSignatureImage(WorkOrder $workOrder): BinaryFileResponse
    {
        $workOrder->loadMissing('signature');

        $path = $workOrder->signature?->signature_path;

        abort_if(empty($path), 404);

        $relativePath = $this->normalizePublicDiskPath($path);
        $disk = Storage::disk('public');

        abort_unless($disk->exists($relativePath), 404);

        return response()->file($disk->path($relativePath), [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    private function resolveWorkOrder(Ddt|Ticket $owner, array $defaults = []): WorkOrder
    {
        $workOrder = $owner->workOrder;

        if ($workOrder) {
            return $workOrder;
        }

        $workOrder = WorkOrder::create(array_merge([
            'status' => WorkOrder::STATUS_OPEN,
            'work_orderable_type' => $owner::class,
            'work_orderable_id' => $owner->getKey(),
        ], $defaults));

        if ($owner instanceof Ddt) {
            $owner->workOrder()->associate($workOrder);
            $owner->save();
        }

        $owner->setRelation('workOrder', $workOrder);

        return $workOrder;
    }

    private function saveWorkOrder(Request $request, WorkOrder $workOrder): void
    {
        $data = $request->validate([
            'team_id' => 'nullable|integer|exists:work_teams,id',
            'worker_ids' => 'array',
            'worker_ids.*' => ['integer', Rule::exists('workers', 'id')->where('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())],
            'status' => 'required|string|in:' . implode(',', WorkOrder::EDITABLE_STATUSES),
            'job_description' => 'nullable|string',
            'internal_notes' => 'nullable|string',
            'customer_notes' => 'nullable|string',
            'scheduled_at' => 'nullable|date',
            'started_at' => 'nullable|date',
            'completed_at' => 'nullable|date',
        ]);

        $workOrder->update([
            'team_id' => $data['team_id'] ?? null,
            'status' => $data['status'],
            'job_description' => $data['job_description'] ?? null,
            'internal_notes' => $data['internal_notes'] ?? null,
            'customer_notes' => $data['customer_notes'] ?? null,
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'started_at' => $data['started_at'] ?? null,
            'completed_at' => $data['completed_at'] ?? null,
        ]);

        $workOrder->workers()->sync($data['worker_ids'] ?? []);
    }

    private function renderEditor(
        Ddt|Ticket $owner,
        WorkOrder $workOrder,
        string $ownerTypeLabel,
        string $ownerReference,
        ?string $ownerTitle,
        ?string $ownerCustomerName,
        string $backUrl,
        string $updateUrl,
        string $backLabel,
        bool $showBillingColumns,
    ): View {
        $teams = WorkTeam::query()->where('is_active', true)->orderBy('name')->get();
        $workers = Worker::query()->forCurrentTenant()->where('is_active', true)->orderBy('name')->get();
        $totalMinutes = (int) $workOrder->timeEntries()->sum('minutes');
        $workOrder->loadMissing(['closedBy', 'reopenedBy']);

        $timeEntries = $workOrder->timeEntries()
            ->withTrashed()
            ->with('worker')
            ->orderByDesc('started_at')
            ->get();

        $activeTimeEntries = $timeEntries->reject(fn (WorkOrderTimeEntry $entry) => $entry->trashed())->values();
        $deletedTimeEntries = $timeEntries->filter(fn (WorkOrderTimeEntry $entry) => $entry->trashed())->values();
        $timeEntryIds = $timeEntries->pluck('id')->map(fn ($id) => (string) $id)->all();

        $timeEntryAuditLogs = empty($timeEntryIds)
            ? collect()
            : AuditLog::query()
                ->where('model_type', WorkOrderTimeEntry::class)
                ->whereIn('model_id', $timeEntryIds)
                ->orderByDesc('id')
                ->limit(50)
                ->get();

        return view('work_orders.edit', compact(
            'owner',
            'workOrder',
            'teams',
            'workers',
            'totalMinutes',
            'activeTimeEntries',
            'deletedTimeEntries',
            'timeEntryAuditLogs',
            'ownerTypeLabel',
            'ownerReference',
            'ownerTitle',
            'ownerCustomerName',
            'backUrl',
            'updateUrl',
            'backLabel',
            'showBillingColumns',
        ));
    }

    private function editorUrlFor(WorkOrder $workOrder): string
    {
        $owner = $workOrder->workOrderable;

        return match (true) {
            $owner instanceof Ticket => route('tickets.work-order.edit', $owner),
            $owner instanceof Ddt => route('ddts.work-order.edit', $owner),
            default => route('work-orders.index'),
        };
    }

    private function logWorkflowAction(string $message, WorkOrder $workOrder, mixed $actor, array $data = []): void
    {
        Log::channel(config('audit.channel', 'audit'))->info($message, [
            'actor' => $actor ? [
                'type' => $actor::class,
                'id' => (string) $actor->getKey(),
                'email' => $actor->email ?? null,
                'name' => $actor->name ?? null,
            ] : null,
            'model' => [
                'type' => WorkOrder::class,
                'id' => (string) $workOrder->id,
            ],
            'request' => [
                'ip' => request()->ip(),
                'method' => request()->method(),
                'url' => request()->fullUrl(),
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

    private function normalizePublicDiskPath(?string $path): string
    {
        $relativePath = ltrim((string) $path, '/');

        foreach (['storage/app/public/', 'app/public/', 'public/', 'storage/'] as $prefix) {
            if (Str::startsWith($relativePath, $prefix)) {
                $relativePath = Str::after($relativePath, $prefix);
            }
        }

        return ltrim($relativePath, '/');
    }
}
