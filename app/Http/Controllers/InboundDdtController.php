<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\InboundDdt;
use App\Models\Product;
use App\Services\ContoTerziService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InboundDdtController extends Controller
{
    public function index(Request $request): View
    {
        $query = InboundDdt::query()->with(['principalCustomer', 'items.product']);

        if ($request->filled('principal_customer_id')) {
            $query->where('principal_customer_id', (int) $request->principal_customer_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $inboundDdts = $query->orderByDesc('document_date')->orderByDesc('id')->paginate(20)->appends($request->query());

        $principals = Customer::query()->where('is_third_party_principal', true)->orderBy('company_name')->get();

        return view('inbound-ddts.index', compact('inboundDdts', 'principals'));
    }

    public function create(): View
    {
        $principals = Customer::query()->where('is_third_party_principal', true)->orderBy('company_name')->get();
        $products = Product::query()->orderBy('name')->get();

        return view('inbound-ddts.create', compact('principals', 'products'));
    }

    public function store(Request $request, ContoTerziService $service): RedirectResponse
    {
        $data = $request->validate([
            'principal_customer_id' => 'required|integer|exists:subjects,id',
            'document_number' => 'required|string|max:255',
            'document_date' => 'required|date',
            'notes' => 'nullable|string',
            'rows' => 'required|array|min:1',
            'rows.*.product_id' => 'required|integer|exists:products,id',
            'rows.*.quantity' => 'required|numeric|min:0.001|regex:/^\d+(\.\d{1,3})?$/',
            'rows.*.batch' => 'nullable|string|max:255',
            'rows.*.line_notes' => 'nullable|string|max:1000',
        ]);

        $inbound = $service->creaDdtCarico(
            (int) $data['principal_customer_id'],
            $data['document_number'],
            $data['document_date'],
            $data['rows'],
            $data['notes'] ?? null
        );

        return redirect()->route('inbound-ddts.show', $inbound)->with('success', 'DDT carico creato con successo.');
    }

    public function show(InboundDdt $inboundDdt, ContoTerziService $service): View
    {
        $inboundDdt->load(['principalCustomer', 'items.product', 'outboundDdts.customer']);
        $availability = $service->getInboundAvailability((int) $inboundDdt->id);

        return view('inbound-ddts.show', compact('inboundDdt', 'availability'));
    }
}
