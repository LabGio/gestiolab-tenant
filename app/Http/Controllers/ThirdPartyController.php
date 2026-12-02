<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Ddt;
use App\Models\InboundDdt;
use App\Services\ContoTerziService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ThirdPartyController extends Controller
{
    public function openInboundDdts(Request $request)
    {
        $data = $request->validate([
            'principal_customer_id' => 'required|integer|exists:subjects,id',
        ]);

        $inbounds = InboundDdt::query()
            ->where('principal_customer_id', (int) $data['principal_customer_id'])
            ->where('status', 'open')
            ->orderByDesc('document_date')
            ->get(['id', 'document_number', 'document_date']);

        return response()->json([
            'inbounds' => $inbounds->map(fn ($inbound) => [
                'id' => (int) $inbound->id,
                'document_number' => $inbound->document_number,
                'document_date' => optional($inbound->document_date)->format('Y-m-d'),
            ]),
        ]);
    }

    public function inboundAvailability(InboundDdt $inboundDdt, ContoTerziService $service)
    {
        return response()->json([
            'rows' => $service->getInboundAvailability((int) $inboundDdt->id),
        ]);
    }

    public function suggestPrice(Request $request, ContoTerziService $service)
    {
        $data = $request->validate([
            'inbound_ddt_id' => 'required|integer|exists:inbound_ddts,id',
            'product_id' => 'required|integer|exists:products,id',
            'quantity' => 'required|numeric|min:0.01',
            'processing_type' => 'nullable|string|max:255',
            'processing_type_id' => 'nullable|integer|exists:processing_types,id',
            'date' => 'nullable|date',
        ]);

        $prepared = $service->preparaRigaScarico(
            (int) $data['inbound_ddt_id'],
            (int) $data['product_id'],
            (float) $data['quantity'],
            isset($data['processing_type_id']) ? (int) $data['processing_type_id'] : null,
            $data['date'] ?? null
        );

        return response()->json($prepared);
    }

    public function availabilityReport(Request $request, ContoTerziService $service)
    {
        $query = InboundDdt::query()->with('principalCustomer')->orderByDesc('document_date')->orderByDesc('id');

        if ($request->filled('principal_customer_id')) {
            $query->where('principal_customer_id', (int) $request->principal_customer_id);
        }

        $inboundDdts = $query->paginate(20)->appends($request->query());
        $principals = Customer::query()->where('is_third_party_principal', true)->orderBy('company_name')->get();

        $availabilityByInboundId = $inboundDdts->getCollection()
            ->mapWithKeys(function (InboundDdt $inbound) use ($service) {
                return [$inbound->id => $service->getInboundAvailability((int) $inbound->id)];
            });

        return view('third-party.reports.availability', compact('inboundDdts', 'principals', 'availabilityByInboundId'));
    }

    public function movementsReport(Request $request)
    {
        $from = $request->input('from_date', now()->startOfMonth()->toDateString());
        $to = $request->input('to_date', now()->toDateString());

        $rows = DB::table('ddt_items')
            ->join('ddts', 'ddts.id', '=', 'ddt_items.ddt_id')
            ->join('subjects as principals', 'principals.id', '=', 'ddts.principal_customer_id')
            ->join('products', 'products.id', '=', 'ddt_items.product_id')
            ->where('ddt_items.tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())
            ->where('ddts.ddt_type', 'third_party_outbound')
            ->whereBetween('ddts.ddt_date', [$from, $to])
            ->orderBy('ddts.ddt_date')
            ->select([
                'ddts.id as ddt_id',
                'ddts.ddt_number',
                'ddts.ddt_date',
                'principals.company_name as principal_name',
                'products.name as product_name',
                'ddt_items.quantity',
                'ddt_items.price',
                'ddt_items.subtotal',
            ])
            ->get();

        $summaryByPrincipal = $rows->groupBy('principal_name')->map(function ($group) {
            return [
                'rows' => $group->count(),
                'total_value' => $group->sum('subtotal'),
            ];
        });

        return view('third-party.reports.movements', compact('rows', 'summaryByPrincipal', 'from', 'to'));
    }
}
