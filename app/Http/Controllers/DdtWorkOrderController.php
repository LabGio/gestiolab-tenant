<?php

namespace App\Http\Controllers;

use App\Models\Ddt;
use App\Models\WorkOrder;
use App\Models\WorkTeam;
use App\Models\Worker;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DdtWorkOrderController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function edit(Ddt $ddt)
    {
        $ddt->load(['customer', 'workOrder.team', 'workOrder.workers', 'workOrder.timeEntries.worker', 'workOrder.signature']);

        $workOrder = $ddt->workOrder;
        if (!$workOrder) {
            $workOrder = WorkOrder::create([
                'status' => WorkOrder::STATUS_OPEN,
                'work_orderable_type' => Ddt::class,
                'work_orderable_id' => $ddt->id,
            ]);
            $ddt->workOrder()->associate($workOrder);
            $ddt->save();
            $ddt->setRelation('workOrder', $workOrder);
        }

        $teams = WorkTeam::query()->where('is_active', true)->orderBy('name')->get();
        $workers = Worker::query()->forCurrentTenant()->where('is_active', true)->orderBy('name')->get();

        $totalMinutes = (int) $workOrder->timeEntries()->sum('minutes');

        return view('ddts.work_order', compact('ddt', 'workOrder', 'teams', 'workers', 'totalMinutes'));
    }

    public function update(Request $request, Ddt $ddt)
    {
        $workOrder = $ddt->workOrder;
        if (!$workOrder) {
            $workOrder = WorkOrder::create([
                'status' => WorkOrder::STATUS_OPEN,
                'work_orderable_type' => Ddt::class,
                'work_orderable_id' => $ddt->id,
            ]);
            $ddt->workOrder()->associate($workOrder);
            $ddt->save();
        }

        $data = $request->validate([
            'team_id' => 'nullable|integer|exists:work_teams,id',
            'worker_ids' => 'array',
            'worker_ids.*' => ['integer', Rule::exists('workers', 'id')->where('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())],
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

        return redirect()->route('ddts.work-order.edit', $ddt)->with('success', 'WorkOrder aggiornata.');
    }
}
