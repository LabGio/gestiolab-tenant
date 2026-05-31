<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Ddt;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Quote;
use App\Models\WorkOrderTimeEntry;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        [$logs, $numbers] = $this->loadLogsAndNumbers($request, includeQueryLogs: false);

        return view('audit.index', [
            'logs' => $logs,
            'numbers' => $numbers,
        ]);
    }

    public function detailed(Request $request)
    {
        [$logs, $numbers] = $this->loadLogsAndNumbers($request);

        return view('audit.detailed', [
            'logs' => $logs,
            'numbers' => $numbers,
        ]);
    }

    public function destroyAll(Request $request)
    {
        if (!Schema::hasTable('audit_logs')) {
            return redirect()
                ->route('audit.index')
                ->with('error', 'Tabella audit_logs non trovata.');
        }

        DB::table('audit_logs')->truncate();

        return redirect()
            ->route('audit.index')
            ->with('success', 'Audit log svuotato.');
    }

    /**
     * @return array{0: \Illuminate\Pagination\LengthAwarePaginator|\Illuminate\Contracts\Pagination\LengthAwarePaginator, 1: array<string, array<int, string>>}
     */
    private function loadLogsAndNumbers(Request $request, bool $includeQueryLogs = true): array
    {
        if (!Schema::hasTable('audit_logs')) {
            $logs = new LengthAwarePaginator([], 0, 50, 1, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]);

            return [$logs, []];
        }

        $query = AuditLog::query();

        $modelType = $request->string('model_type')->toString();
        if ($modelType !== '') {
            $query->where('model_type', $modelType);
        }

        $actorType = $request->string('actor_type')->toString();
        if ($actorType !== '') {
            $query->where('actor_type', $actorType);
        }

        $workOrderId = $request->integer('work_order_id');
        if ($workOrderId > 0) {
            $timeEntryIds = WorkOrderTimeEntry::withTrashed()
                ->where('work_order_id', $workOrderId)
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->all();

            if (empty($timeEntryIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where('model_type', WorkOrderTimeEntry::class)
                    ->whereIn('model_id', $timeEntryIds);
            }
        }

        if (!$includeQueryLogs) {
            $query->where('message', '!=', 'db.query');
        }

        $logs = $query
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        // Build document-number maps for the current page (avoid N+1 in Blade)
        $idsByType = [];
        foreach ($logs as $log) {
            $type = $log->model_type;
            $id = $log->model_id;
            if (!$type || !$id) {
                continue;
            }
            $idsByType[$type][] = (int) $id;
        }

        $numbers = [];

        $ddtIds = $idsByType[Ddt::class] ?? [];
        if (!empty($ddtIds)) {
            $numbers[Ddt::class] = Ddt::query()
                ->whereIn('id', array_values(array_unique($ddtIds)))
                ->pluck('ddt_number', 'id')
                ->filter()
                ->all();
        }

        $invoiceIds = $idsByType[Invoice::class] ?? [];
        if (!empty($invoiceIds)) {
            $numbers[Invoice::class] = Invoice::query()
                ->whereIn('id', array_values(array_unique($invoiceIds)))
                ->pluck('invoice_number', 'id')
                ->filter()
                ->all();
        }

        $orderIds = $idsByType[Order::class] ?? [];
        if (!empty($orderIds)) {
            $numbers[Order::class] = Order::query()
                ->whereIn('id', array_values(array_unique($orderIds)))
                ->pluck('order_number', 'id')
                ->filter()
                ->all();
        }

        $quoteIds = $idsByType[Quote::class] ?? [];
        if (!empty($quoteIds)) {
            $numbers[Quote::class] = Quote::query()
                ->whereIn('id', array_values(array_unique($quoteIds)))
                ->pluck('quote_number', 'id')
                ->filter()
                ->all();
        }

        return [$logs, $numbers];
    }
}
