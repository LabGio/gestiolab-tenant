<?php

namespace App\Http\Controllers;

use App\Models\Ddt;
use App\Models\Address;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Services\CompanyService;
use App\Services\CreateDdtFromOrders;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class DdtController extends Controller
{
    private CompanyService $companyService;

    public function __construct(CompanyService $companyService)
    {
        $this->middleware('auth');
        $this->companyService = $companyService;
    }

    public function index()
    {
        $perPage = request('per_page', 10);
        $search = request('search', null);
        $sort = request('sort', 'id');
        $direction = request('direction', 'asc') === 'desc' ? 'desc' : 'asc';

        $query = Ddt::query();

        if ($search) {
            $statusIt = [
                'draft' => 'Bozza',
                'sent' => 'Inviato',
                'delivered' => 'Consegnato',
            ];
            $searchNormalized = strtolower(trim((string) $search));
            $matchingStatusCodes = [];
            if ($searchNormalized !== '') {
                foreach ($statusIt as $code => $label) {
                    if (str_contains(strtolower($label), $searchNormalized)) {
                        $matchingStatusCodes[] = $code;
                    }
                }
            }

            $query->where(function ($q) use ($search, $matchingStatusCodes) {
                $q->where('ddt_number', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->when(!empty($matchingStatusCodes), function ($qs) use ($matchingStatusCodes) {
                      $qs->orWhereIn('status', $matchingStatusCodes);
                  })
                  ->orWhereHas('customer', function ($qc) use ($search) {
                      $qc->where('company_name', 'like', "%{$search}%");
                  });
            });
        }

        $allowedSorts = ['id', 'ddt_number', 'ddt_date', 'total', 'status', 'created_at', 'customer'];

        if (in_array($sort, $allowedSorts, true)) {
            if ($sort === 'customer') {
                $query->leftJoin('customers', 'ddts.customer_id', '=', 'customers.id')
                      ->select('ddts.*')
                      ->orderBy('customers.company_name', $direction);
            } else {
                $query->orderBy($sort, $direction);
            }
        }

        $ddts = $query->with('customer')->paginate($perPage)->appends(request()->query());

        return view('ddts.index', compact('ddts'));
    }

    public function create()
    {
        $customers = Customer::all();
        $products = Product::with(['serials:id,product_id,serial_number'])->get();

        $productCatalog = $products->map(function ($p) {
            return [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'barcode' => $p->barcode,
                'description' => $p->description,
                'selling_price' => $p->selling_price,
                'vat_rate' => $p->vat_rate,
                'serials' => $p->serials ? $p->serials->pluck('serial_number')->filter()->values()->all() : [],
            ];
        })->values()->all();

        $year = now()->year;

        $seqs = Ddt::whereYear('ddt_date', $year)
            ->pluck('ddt_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos($num, '-');
                return $pos !== false ? (int) substr($num, $pos + 1) : 0;
            })->toArray();

        $seq = 1;
        while (in_array($seq, $seqs, true)) {
            $seq++;
        }

        $nextDdtNumber = sprintf('DDT%d-%06d', $year, $seq);

        $ddts = Ddt::whereNotNull('ddt_number')->get(['ddt_number', 'ddt_date']);
        $ddtSeqs = [];
        foreach ($ddts as $d) {
            $y = $d->ddt_date ? \Carbon\Carbon::parse($d->ddt_date)->year : now()->year;
            $pos = strrpos($d->ddt_number, '-');
            $s = $pos !== false ? (int) substr($d->ddt_number, $pos + 1) : 0;
            $ddtSeqs[$y][] = $s;
        }

        return view('ddts.create', compact('customers', 'products', 'productCatalog', 'nextDdtNumber', 'ddtSeqs'));
    }

    public function customerShippingAddresses(Request $request)
    {
        $data = $request->validate([
            'customer_name' => 'required|string|max:255|exists:customers,company_name',
        ]);

        $customer = Customer::where('company_name', $data['customer_name'])->firstOrFail();

        $addresses = Address::query()
            ->where('customer_id', $customer->id)
            ->where('address_type', 'SHIPPING')
            ->orderByDesc('is_default')
            ->orderBy('address_id')
            ->get();

        $formatted = $addresses->map(function (Address $a) {
            $street = trim(($a->street ?? '') . (empty($a->street_number) ? '' : ' ' . $a->street_number));
            $cityLine = trim(($a->zip_code ?? '') . ' ' . ($a->city ?? ''));
            if (!empty($a->province)) {
                $cityLine = trim($cityLine . ' (' . strtoupper((string) $a->province) . ')');
            }

            $parts = array_values(array_filter([
                $a->recipient_name ? (string) $a->recipient_name : null,
                $street,
                $a->additional_info ? (string) $a->additional_info : null,
                $cityLine,
                (!empty($a->country_code) && strtoupper((string) $a->country_code) !== 'IT') ? strtoupper((string) $a->country_code) : null,
            ], fn ($v) => $v !== null && trim((string) $v) !== ''));

            return [
                'id' => (int) $a->address_id,
                'label' => implode(' — ', $parts),
                'is_default' => (bool) $a->is_default,
            ];
        })->values();

        return response()->json([
            'customer_id' => (int) $customer->id,
            'addresses' => $formatted,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'customer_name' => 'required|string|max:255|exists:customers,company_name',
            'shipping_address_id' => 'nullable|integer|exists:addresses,address_id',
            'ddt_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
            'items' => 'array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
        ]);

        $customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

        $shippingAddressId = $request->filled('shipping_address_id') ? (int) $request->shipping_address_id : null;
        if ($shippingAddressId) {
            $valid = Address::query()
                ->where('address_id', $shippingAddressId)
                ->where('customer_id', $customer->id)
                ->where('address_type', 'SHIPPING')
                ->exists();

            if (!$valid) {
                throw ValidationException::withMessages([
                    'shipping_address_id' => 'Indirizzo di spedizione non valido per il cliente selezionato.',
                ]);
            }
        }

        $ddt = Ddt::create([
            'customer_id' => $customer->id,
            'shipping_address_id' => $shippingAddressId,
            'ddt_date' => $request->ddt_date,
            'total' => $request->total,
            'status' => $request->status,
            'notes' => $request->notes ?? null,
        ]);

        if ($request->filled('ddt_number')) {
            $ddt->ddt_number = $request->ddt_number;
            $ddt->saveQuietly();
        }

        if ($request->has('items')) {
            foreach ($request->items as $itemData) {
                $product = Product::findOrFail((int) $itemData['product_id']);
                $resolvedName = (string) ($product->name ?? '');
                $itemData['nameproduct'] = function_exists('mb_substr')
                    ? mb_substr($resolvedName, 0, 100)
                    : substr($resolvedName, 0, 100);
                $itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
                $itemData['description'] = $itemData['description'] ?? $product->description ?? null;
                $itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
                $itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;
                $ddt->items()->create($itemData);
            }
        }

        return redirect()->route('ddts.index')->with('success', 'DDT creato con successo.');
    }

    public function storeFromOrders(Request $request, CreateDdtFromOrders $service)
    {
        $request->validate([
            'order_ids' => 'required|array|min:1',
            'order_ids.*' => 'integer|exists:orders,id',
        ]);

        $orders = Order::whereIn('id', $request->order_ids)->get();
        $ddt = $service->execute($orders);

        return redirect()->route('ddts.show', $ddt)->with('success', 'DDT creato correttamente dagli ordini selezionati.');
    }

    public function show(string $id)
    {
		$ddt = Ddt::with(
            'customer',
            'shippingAddress',
            'items.product',
            'items.orderItem.order',
            'order',
            'invoice',
            'workOrder.team',
            'workOrder.workers',
            'workOrder.timeEntries.worker',
            'workOrder.signature'
        )->findOrFail($id);
        return view('ddts.show', compact('ddt'));
    }

    public function edit(string $id)
    {
		$ddt = Ddt::with('customer', 'items.product')->findOrFail($id);
        $customers = Customer::all();
        $products = Product::with(['serials:id,product_id,serial_number'])->get();

        $productCatalog = $products->map(function ($p) {
            return [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'barcode' => $p->barcode,
                'description' => $p->description,
                'selling_price' => $p->selling_price,
                'vat_rate' => $p->vat_rate,
                'serials' => $p->serials ? $p->serials->pluck('serial_number')->filter()->values()->all() : [],
            ];
        })->values()->all();

        $ddtYear = $ddt->ddt_date ? \Carbon\Carbon::parse($ddt->ddt_date)->year : now()->year;

        $seqs = Ddt::whereYear('ddt_date', $ddtYear)
            ->where('id', '!=', $ddt->id)
            ->pluck('ddt_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos($num, '-');
                return $pos !== false ? (int) substr($num, $pos + 1) : 0;
            })->toArray();

        $seq = 1;
        while (in_array($seq, $seqs, true)) {
            $seq++;
        }

        $year = $ddtYear;
        $nextDdtNumber = sprintf('DDT%d-%06d', $year, $seq);

        $ddts = Ddt::whereNotNull('ddt_number')->get(['ddt_number', 'ddt_date']);
        $ddtSeqs = [];
        foreach ($ddts as $d) {
            $y = $d->ddt_date ? \Carbon\Carbon::parse($d->ddt_date)->year : now()->year;
            $pos = strrpos($d->ddt_number, '-');
            $s = $pos !== false ? (int) substr($d->ddt_number, $pos + 1) : 0;
            if ($d->id != $ddt->id) {
                $ddtSeqs[$y][] = $s;
            }
        }

        return view('ddts.edit', compact('ddt', 'customers', 'products', 'productCatalog', 'nextDdtNumber', 'ddtSeqs'));
    }

    public function update(Request $request, string $id)
    {
        $request->validate([
            'customer_name' => 'required|string|max:255|exists:customers,company_name',
            'shipping_address_id' => 'nullable|integer|exists:addresses,address_id',
            'ddt_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
            'items' => 'array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
        ]);

        $customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

        $shippingAddressId = $request->filled('shipping_address_id') ? (int) $request->shipping_address_id : null;
        if ($shippingAddressId) {
            $valid = Address::query()
                ->where('address_id', $shippingAddressId)
                ->where('customer_id', $customer->id)
                ->where('address_type', 'SHIPPING')
                ->exists();

            if (!$valid) {
                throw ValidationException::withMessages([
                    'shipping_address_id' => 'Indirizzo di spedizione non valido per il cliente selezionato.',
                ]);
            }
        }

        $ddt = Ddt::findOrFail($id);
        $ddt->update([
            'customer_id' => $customer->id,
            'shipping_address_id' => $shippingAddressId,
            'ddt_date' => $request->ddt_date,
            'total' => $request->total,
            'status' => $request->status,
            'notes' => $request->notes ?? null,
        ]);

        if ($request->filled('ddt_number')) {
            $ddt->ddt_number = $request->ddt_number;
            $ddt->saveQuietly();
        }

        // replace items
        $ddt->items()->delete();

        if ($request->has('items')) {
            foreach ($request->items as $itemData) {
                $product = Product::findOrFail((int) $itemData['product_id']);
                $resolvedName = (string) ($product->name ?? '');
                $itemData['nameproduct'] = function_exists('mb_substr')
                    ? mb_substr($resolvedName, 0, 100)
                    : substr($resolvedName, 0, 100);
                $itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
                $itemData['description'] = $itemData['description'] ?? $product->description ?? null;
                $itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
                $itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;
                $ddt->items()->create($itemData);
            }
        }

        return redirect()->route('ddts.index')->with('success', 'DDT aggiornato con successo.');
    }

    public function destroy(string $id)
    {
        $ddt = Ddt::findOrFail($id);
        $ddt->delete();

        return redirect()->route('ddts.index')->with('success', 'DDT eliminato con successo.');
    }

    public function pdf(string $id)
    {
		$ddt = Ddt::with('customer', 'shippingAddress', 'items', 'workOrder.signature', 'workOrder.timeEntries')->findOrFail($id);

        $companyData = $this->companyService->getCompanyDataForPdf();

        $pdf = PDF::loadView('ddts.pdf', compact('ddt', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait');

        $filename = 'ddt_' . ($ddt->ddt_number ?: $ddt->id) . '.pdf';
        return $pdf->stream($filename);
    }
}
