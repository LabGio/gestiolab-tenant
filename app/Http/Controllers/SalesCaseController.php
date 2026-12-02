<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesCase;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SalesCaseController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware('role:admin');
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'agent_id' => ['nullable', 'integer', Rule::exists('agents', 'id')->where('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())],
            'status' => ['nullable', 'string'],
            'customer_id' => ['nullable', 'integer', 'exists:subjects,id'],
            'customer' => ['nullable', 'string', 'max:255'],
        ]);

        $salesCases = SalesCase::query()
            ->with(['agent', 'customer', 'product', 'quote.order'])
            ->when(!empty($filters['agent_id']), fn ($query) => $query->where('agent_id', $filters['agent_id']))
            ->when(!empty($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(!empty($filters['customer_id']), fn ($query) => $query->where('customer_id', $filters['customer_id']))
            ->when(!empty($filters['customer']), function ($query) use ($filters) {
                $query->whereHas('customer', function ($customerQuery) use ($filters) {
                    $customerQuery->where('company_name', 'like', '%' . $filters['customer'] . '%');
                });
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $agents = Agent::query()->forCurrentTenant()->where('is_active', true)->orderBy('name')->get();
        $customers = Customer::query()->orderBy('company_name')->get(['id', 'company_name']);
        $statusLabels = SalesCase::STATUS_LABELS;

        return view('sales_cases.index', compact('salesCases', 'agents', 'customers', 'statusLabels', 'filters'));
    }

    public function create()
    {
        return view('sales_cases.create', $this->formData(new SalesCase([
            'status' => SalesCase::STATUS_UNASSIGNED,
            'priority' => 'media',
        ])));
    }

    public function store(Request $request)
    {
        $data = $this->validatedData($request);
        $data = $this->normalizeAssignmentStatus($data);
        $data['created_by'] = $request->user()->id;
        $data['updated_by'] = $request->user()->id;
        $data = $this->normalizeStatusDates($data, null);

        SalesCase::create($data);

        return redirect()->route('sales-cases.index')->with('success', 'Pratica agente creata con successo.');
    }

    public function edit(SalesCase $salesCase)
    {
        return view('sales_cases.edit', $this->formData($salesCase));
    }

    public function update(Request $request, SalesCase $salesCase)
    {
        $data = $this->validatedData($request);
        $data = $this->normalizeAssignmentStatus($data);
        $data['updated_by'] = $request->user()->id;
        $data = $this->normalizeStatusDates($data, $salesCase);

        $salesCase->update($data);

        return redirect()->route('sales-cases.index')->with('success', 'Pratica agente aggiornata con successo.');
    }

    public function report(Request $request)
    {
        $filters = $request->validate([
            'agent_id' => ['nullable', 'integer', Rule::exists('agents', 'id')->where('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
        ]);

        $fromDate = $filters['from_date'] ?? now()->startOfMonth()->toDateString();
        $toDate = $filters['to_date'] ?? now()->endOfMonth()->toDateString();

        $query = SalesCase::query()
            ->with(['agent', 'customer'])
            ->whereDate('created_at', '>=', $fromDate)
            ->whereDate('created_at', '<=', $toDate)
            ->when(!empty($filters['agent_id']), fn ($builder) => $builder->where('agent_id', $filters['agent_id']));

        $salesCases = $query->latest('id')->get();

        $byStatus = collect(SalesCase::STATUS_LABELS)
            ->map(function ($label, $status) use ($salesCases) {
                $items = $salesCases->where('status', $status);

                return [
                    'status' => $status,
                    'label' => $label,
                    'count' => $items->count(),
                    'value' => (float) $items->sum('expected_value'),
                ];
            })
            ->values();

        $byAgent = $salesCases
            ->groupBy(fn ($salesCase) => $salesCase->agent?->name ?? 'Non assegnato')
            ->map(function ($items, $agentName) {
                return [
                    'agent_name' => $agentName,
                    'total' => $items->count(),
                    'won' => $items->where('status', SalesCase::STATUS_WON)->count(),
                    'lost' => $items->where('status', SalesCase::STATUS_LOST)->count(),
                    'open' => $items->whereIn('status', SalesCase::openStatuses())->count(),
                ];
            })
            ->sortBy('agent_name')
            ->values();

        $agents = Agent::query()->forCurrentTenant()->where('is_active', true)->orderBy('name')->get();

        return view('sales_cases.report', compact('salesCases', 'byStatus', 'byAgent', 'agents', 'fromDate', 'toDate', 'filters'));
    }

    private function formData(SalesCase $salesCase): array
    {
        return [
            'salesCase' => $salesCase,
            'agents' => Agent::query()->forCurrentTenant()->where('is_active', true)->orderBy('name')->get(),
            'customers' => Customer::query()->orderBy('company_name')->get(['id', 'company_name']),
            'products' => Product::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'statusLabels' => SalesCase::STATUS_LABELS,
            'priorities' => [
                'bassa' => 'Bassa',
                'media' => 'Media',
                'alta' => 'Alta',
            ],
        ];
    }

    private function validatedData(Request $request): array
    {
        return $request->validate([
            'customer_id' => ['required', 'integer', 'exists:subjects,id'],
            'agent_id' => ['nullable', 'integer', Rule::exists('agents', 'id')->where('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'internal_notes' => ['nullable', 'string'],
            'agent_notes' => ['nullable', 'string'],
            'status' => ['required', 'string', 'in:' . implode(',', array_keys(SalesCase::STATUS_LABELS))],
            'priority' => ['required', 'string', 'in:bassa,media,alta'],
            'result_reason' => ['nullable', 'string', 'max:255'],
            'expected_value' => ['nullable', 'numeric', 'min:0'],
        ]);
    }

    private function normalizeAssignmentStatus(array $data): array
    {
        if (empty($data['agent_id']) && $data['status'] === SalesCase::STATUS_PENDING) {
            $data['status'] = SalesCase::STATUS_UNASSIGNED;
        }

        if (!empty($data['agent_id']) && $data['status'] === SalesCase::STATUS_UNASSIGNED) {
            $data['status'] = SalesCase::STATUS_PENDING;
        }

        return $data;
    }

    private function normalizeStatusDates(array $data, ?SalesCase $salesCase): array
    {
        $currentStatus = $salesCase?->status;

        if ($data['status'] === SalesCase::STATUS_ACCEPTED && !$salesCase?->accepted_at) {
            $data['accepted_at'] = now();
        }

        if ($data['status'] === SalesCase::STATUS_IN_PROGRESS && !$salesCase?->accepted_at) {
            $data['accepted_at'] = now();
        }

        if (in_array($data['status'], [SalesCase::STATUS_WON, SalesCase::STATUS_LOST], true)) {
            $data['closed_at'] = now();
            $data['last_outcome_at'] = now();
            if (!$salesCase?->accepted_at) {
                $data['accepted_at'] = now();
            }
        } elseif ($data['status'] === SalesCase::STATUS_REJECTED_BY_AGENT) {
            $data['closed_at'] = null;
            $data['last_outcome_at'] = now();
        } elseif ($currentStatus && in_array($currentStatus, [SalesCase::STATUS_WON, SalesCase::STATUS_LOST], true)) {
            $data['closed_at'] = null;
        }

        return $data;
    }
}
