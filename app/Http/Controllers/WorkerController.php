<?php

namespace App\Http\Controllers;

use App\Support\PolymorphicDeleteConstraint;
use App\Support\AccountEmailValidation;
use Illuminate\Database\QueryException;
use App\Models\Ddt;
use App\Models\Ticket;
use App\Models\WorkOrder;
use App\Models\WorkOrderTimeEntry;
use App\Models\WorkTeam;
use App\Models\Worker;
use App\Services\TenantContext;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as PasswordBroker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WorkerController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index()
    {
        $workers = Worker::query()->forCurrentTenant()->orderBy('name')->paginate(20);
        return view('workers.index', compact('workers'));
    }

    public function hoursReport(Request $request)
    {
        $filters = $this->validatedHoursReportFilters($request);
        $workers = Worker::query()->forCurrentTenant()->orderBy('name')->get();
        $teams = WorkTeam::query()->where('is_active', true)->orderBy('name')->get();
        $entries = $this->hoursReportEntries($filters);

        $summary = $entries
            ->groupBy('worker_id')
            ->map(function ($group) {
                $firstEntry = $group->first();

                return [
                    'worker' => $firstEntry?->worker,
                    'entries_count' => $group->count(),
                    'minutes' => (int) $group->sum('minutes'),
                    'included_minutes' => (int) $group->sum('included_minutes'),
                    'extra_minutes' => (int) $group->sum('extra_minutes'),
                    'deferred_minutes' => (int) $group->sum('deferred_minutes'),
                ];
            })
            ->sortBy(function (array $row) {
                return strtolower((string) ($row['worker']?->name ?? ''));
            })
            ->values();

        $totals = [
            'minutes' => (int) $entries->sum('minutes'),
            'included_minutes' => (int) $entries->sum('included_minutes'),
            'extra_minutes' => (int) $entries->sum('extra_minutes'),
            'deferred_minutes' => (int) $entries->sum('deferred_minutes'),
            'entries_count' => $entries->count(),
            'workers_count' => $summary->count(),
        ];

        return view('workers.hours-report', compact(
            'entries',
            'filters',
            'summary',
            'teams',
            'totals',
            'workers',
        ));
    }

    public function exportHoursReportCsv(Request $request): StreamedResponse
    {
        $filters = $this->validatedHoursReportFilters($request);
        $entries = $this->hoursReportEntries($filters);
        $filename = 'worker_hours_report_' . now()->format('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($entries): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['data', 'operaio', 'team', 'stato_workorder', 'workorder_id', 'contesto', 'cliente', 'minuti', 'incluse', 'extra', 'differite', 'nota']);

            foreach ($entries as $entry) {
                $owner = $entry->workOrder?->workOrderable;
                $ownerLabel = match (true) {
                    $owner instanceof Ticket => 'Ticket #' . $owner->id,
                    $owner instanceof Ddt => 'DDT ' . ($owner->ddt_number ?: ('#' . $owner->id)),
                    default => 'WorkOrder #' . $entry->work_order_id,
                };

                fputcsv($handle, [
                    optional($entry->started_at)->format('Y-m-d H:i'),
                    $entry->worker?->name,
                    $entry->workOrder?->team?->name,
                    $entry->workOrder?->status_label,
                    $entry->work_order_id,
                    $ownerLabel,
                    $owner?->customer?->company_name,
                    $entry->minutes ?? 0,
                    $entry->included_minutes ?? 0,
                    $entry->extra_minutes ?? 0,
                    $entry->deferred_minutes ?? 0,
                    $entry->note,
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function create()
    {
        return redirect()->route('users.create', ['role' => 'worker']);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('account_email_registry', 'email')],
            'is_active' => 'sometimes|boolean',
        ]);

        $data['password'] = Hash::make(Str::random(32));
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        $worker = new Worker($data);
        $worker->tenant()->associate(app(TenantContext::class)->current());
        AccountEmailValidation::run(fn () => $worker->save());

        $status = PasswordBroker::broker('workers')->sendResetLink(['email' => $worker->email]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return redirect()->route('workers.index')->with('success', 'Operaio creato con successo. Email di reset password inviata.');
        }

        return redirect()->route('workers.index')->with('warning', 'Operaio creato con successo, ma non è stato possibile inviare la mail di reset password.');
    }

    public function edit(Worker $worker)
    {
        return view('workers.edit', compact('worker'));
    }

    public function update(Request $request, Worker $worker)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('account_email_registry', 'email')->ignore($worker->normalized_account_email, 'email')],
            'is_active' => 'sometimes|boolean',
        ]);

        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        AccountEmailValidation::run(fn () => $worker->update($data));

        return redirect()->route('workers.index')->with('success', 'Operaio aggiornato con successo.');
    }

    public function sendPasswordReset(Worker $worker)
    {
        $status = PasswordBroker::broker('workers')->sendResetLink(['email' => $worker->email]);

        if ($status === PasswordBroker::RESET_LINK_SENT) {
            return back()->with('success', 'Email di reset password inviata all\'operaio.');
        }

        return back()->with('error', 'Impossibile inviare la mail di reset password all\'operaio.');
    }

    public function destroy(Worker $worker)
    {
        try {
            $worker->delete();
        } catch (QueryException $exception) {
            if (!PolymorphicDeleteConstraint::matches($exception, [
                'work_orders.closed_by.worker', 'work_orders.reopened_by.worker',
                'agenda_items.created_by.worker', 'agenda_items.updated_by.worker',
            ])) {
                throw $exception;
            }

            return back()->with('error', 'Operaio collegato a eventi agenda o WorkOrder: eliminazione non consentita.');
        }
        return redirect()->route('workers.index')->with('success', 'Operaio eliminato con successo.');
    }

    private function validatedHoursReportFilters(Request $request): array
    {
        $data = $request->validate([
            'from_date' => 'nullable|date',
            'to_date' => 'nullable|date|after_or_equal:from_date',
            'worker_id' => ['nullable', 'integer', Rule::exists('workers', 'id')->where('tenant_id', app(TenantContext::class)->current()->getKey())],
            'team_id' => 'nullable|integer|exists:work_teams,id',
            'status' => 'nullable|string|in:' . implode(',', array_keys(WorkOrder::STATUS_LABELS)),
        ]);

        return [
            'from_date' => $data['from_date'] ?? now()->startOfMonth()->toDateString(),
            'to_date' => $data['to_date'] ?? now()->endOfMonth()->toDateString(),
            'worker_id' => isset($data['worker_id']) ? (int) $data['worker_id'] : null,
            'team_id' => isset($data['team_id']) ? (int) $data['team_id'] : null,
            'status' => $data['status'] ?? '',
        ];
    }

    private function hoursReportEntries(array $filters)
    {
        $entries = WorkOrderTimeEntry::query()
            ->whereHas('workOrder')
            ->with(['worker', 'workOrder.team', 'workOrder.workOrderable'])
            ->whereDate('started_at', '>=', $filters['from_date'])
            ->whereDate('started_at', '<=', $filters['to_date'])
            ->when($filters['worker_id'], function ($query, $workerId) {
                $query->where('worker_id', $workerId);
            })
            ->when($filters['team_id'] || $filters['status'] !== '', function ($query) use ($filters) {
                $query->whereHas('workOrder', function ($workOrderQuery) use ($filters) {
                    if ($filters['team_id']) {
                        $workOrderQuery->where('team_id', $filters['team_id']);
                    }

                    if ($filters['status'] !== '') {
                        $workOrderQuery->where('status', $filters['status']);
                    }
                });
            })
            ->orderByDesc('started_at')
            ->get();

        $entries->loadMorph('workOrder.workOrderable', [
            Ticket::class => ['customer'],
            Ddt::class => ['customer'],
        ]);

        return $entries;
    }
}
