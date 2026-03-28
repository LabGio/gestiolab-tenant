<?php

namespace App\Http\Controllers;

use App\Models\WorkOrder;
use App\Models\WorkOrderSignature;
use App\Models\WorkOrderTimeEntry;
use App\Models\Worker;
use App\Services\SubscriptionHourService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class WorkerPortalWorkOrderController extends Controller
{
    public function __construct()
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

        $workOrder->load(['workOrderable', 'team', 'workers', 'timeEntries' => function ($q) use ($worker) {
            $q->where('worker_id', $worker->id)->orderByDesc('started_at');
        }, 'signature']);
        $workOrder->loadMorph('workOrderable', [
            \App\Models\Ddt::class => ['customer'],
            \App\Models\Ticket::class => ['customer'],
        ]);

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        $openEntry = $workOrder->timeEntries()
            ->where('worker_id', $worker->id)
            ->whereNull('ended_at')
            ->orderByDesc('started_at')
            ->first();

        $totalMinutes = (int) $workOrder->timeEntries()->sum('minutes');

        return view('wo.work_orders.show', compact('workOrder', 'worker', 'openEntry', 'totalMinutes'));
    }

    public function startTime(Request $request, WorkOrder $workOrder)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        $alreadyOpen = $workOrder->timeEntries()
            ->where('worker_id', $worker->id)
            ->whereNull('ended_at')
            ->exists();

        if ($alreadyOpen) {
            return back()->with('warning', 'Hai già un timer aperto.');
        }

        WorkOrderTimeEntry::create([
            'work_order_id' => $workOrder->id,
            'worker_id' => $worker->id,
            'started_at' => now(),
            'ended_at' => null,
            'minutes' => null,
            'note' => $request->input('note'),
        ]);

        if (empty($workOrder->started_at)) {
            $workOrder->forceFill(['started_at' => now()])->saveQuietly();
        }

        if ($workOrder->status === WorkOrder::STATUS_OPEN) {
            $workOrder->forceFill(['status' => WorkOrder::STATUS_IN_PROGRESS])->saveQuietly();
        }

        return redirect()->route('wo.work-orders.show', $workOrder)->with('success', 'Timer avviato.');
    }

    public function stopTime(WorkOrder $workOrder, SubscriptionHourService $subscriptionHourService)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

        $entry = $workOrder->timeEntries()
            ->where('worker_id', $worker->id)
            ->whereNull('ended_at')
            ->orderByDesc('started_at')
            ->first();

        if (!$entry) {
            return back()->with('warning', 'Nessun timer aperto.');
        }

        try {
            DB::transaction(function () use ($workOrder, $entry, $subscriptionHourService) {
                $endedAt = now();
                $minutes = max(0, (int) $entry->started_at->diffInMinutes($endedAt));

                $entry->update([
                    'ended_at' => $endedAt,
                    'minutes' => $minutes,
                ]);

                if ($workOrder->workOrderable instanceof \App\Models\Ticket) {
                    $subscriptionHourService->allocateWorkOrderTimeEntry($workOrder->workOrderable, $entry);
                }
            });
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('wo.work-orders.show', $workOrder)->with('success', 'Timer fermato.');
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

        return view('wo.work_orders.signature', compact('workOrder', 'worker'));
    }

    public function storeSignature(Request $request, WorkOrder $workOrder)
    {
        /** @var Worker $worker */
        $worker = Auth::guard('worker')->user();

        abort_unless($workOrder->isAccessibleByWorker($worker), 403);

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

        $fileName = 'wo_' . $workOrder->id . '_' . now()->format('Ymd_His') . '_' . Str::random(8) . '.png';
        $path = 'workorder-signatures/' . $fileName;

        Storage::disk('public')->put($path, $binary);

        $signature = $workOrder->signature;
        $payload = [
            'signed_by_name' => $data['signed_by_name'],
            'signed_at' => now(),
            'signature_path' => $path,
            'signature_mime' => 'image/png',
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ];

        if ($signature) {
            $signature->update($payload);
        } else {
            $workOrder->signature()->create($payload);
        }

        if ($workOrder->status !== WorkOrder::STATUS_SIGNED) {
            $workOrder->forceFill(['status' => WorkOrder::STATUS_SIGNED])->saveQuietly();
        }

        if (empty($workOrder->completed_at)) {
            $workOrder->forceFill(['completed_at' => now()])->saveQuietly();
        }

        return redirect()->route('wo.work-orders.show', $workOrder)->with('success', 'Firma salvata.');
    }
}
