<?php

namespace App\Http\Controllers;

use App\Models\Ddt;
use App\Models\Ticket;
use App\Models\WorkOrder;
use App\Models\WorkTeam;
use App\Models\Worker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WorkOrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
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
        $this->saveWorkOrder($request, $this->resolveWorkOrder($ddt));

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
        $this->saveWorkOrder($request, $this->resolveWorkOrder($ticket, [
            'job_description' => $ticket->description ?: $ticket->title,
        ]));

        return redirect()->route('tickets.work-order.edit', $ticket)->with('success', 'WorkOrder aggiornata.');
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

        $workOrder = $owner->workOrder()->create(array_merge([
            'status' => WorkOrder::STATUS_OPEN,
        ], $defaults));

        $owner->setRelation('workOrder', $workOrder);

        return $workOrder;
    }

    private function saveWorkOrder(Request $request, WorkOrder $workOrder): void
    {
        $data = $request->validate([
            'team_id' => 'nullable|integer|exists:work_teams,id',
            'worker_ids' => 'array',
            'worker_ids.*' => 'integer|exists:workers,id',
            'status' => 'required|string|max:50',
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
        $workers = Worker::query()->where('is_active', true)->orderBy('name')->get();
        $totalMinutes = (int) $workOrder->timeEntries()->sum('minutes');

        return view('work_orders.edit', compact(
            'owner',
            'workOrder',
            'teams',
            'workers',
            'totalMinutes',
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
