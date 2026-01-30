<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Ddt;
use App\Services\CreateDdtFromOrder;
use App\Services\CreateInvoiceFromOrder;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Services\CompanyService;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    private CompanyService $companyService;

    public function __construct(CompanyService $companyService)
    {
        $this->middleware('auth');
        $this->companyService = $companyService;
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $perPage = request('per_page', 10);
        $search = request('search', null);
        $sort = request('sort', 'id');
        $direction = request('direction', 'asc') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['id', 'order_number', 'order_date', 'total', 'status', 'created_at', 'customer'];

        $query = Order::query();

        // allow searching by order number, customer name and status
        if ($search) {
            $statusIt = [
                'pending' => 'In attesa',
                'processing' => 'In lavorazione',
                'shipped' => 'Spedito',
                'delivered' => 'Consegnato',
                'new' => 'Nuovo',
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
                $q->where('order_number', 'like', "%{$search}%")
                  ->orWhere('status', 'like', "%{$search}%")
                  ->when(!empty($matchingStatusCodes), function ($qs) use ($matchingStatusCodes) {
                      $qs->orWhereIn('status', $matchingStatusCodes);
                  })
                  ->orWhereHas('customer', function ($qc) use ($search) {
                      $qc->where('company_name', 'like', "%{$search}%");
                  });
            });
        }

        // handle sorting, including customer name
        if (in_array($sort, $allowedSorts, true)) {
            if ($sort === 'customer') {
                $query->leftJoin('customers', 'orders.customer_id', '=', 'customers.id')
                      ->select('orders.*')
                      ->orderBy('customers.company_name', $direction);
            } else {
                $query->orderBy($sort, $direction);
            }
        }

        $orders = $query->with('customer')->paginate($perPage)->appends(request()->query());

        return view('orders.index', compact('orders'));
    }

    /**
     * Show the form for creating a new resource.
     */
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
        // Compute next order number by inspecting existing order_number values
        $year = now()->year;

        $seqs = Order::whereYear('order_date', $year)
            ->pluck('order_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos($num, '-');
                return $pos !== false ? (int) substr($num, $pos + 1) : 0;
            })->toArray();

        $seq = 1;
        while (in_array($seq, $seqs, true)) {
            $seq++;
        }

        $nextOrderNumber = sprintf('ORD%d-%06d', $year, $seq);

        // prepare order sequences per year for client-side preview
        $orders = Order::whereNotNull('order_number')->get(['order_number', 'order_date']);
        $orderSeqs = [];
        foreach ($orders as $o) {
            $y = $o->order_date ? \Carbon\Carbon::parse($o->order_date)->year : now()->year;
            $pos = strrpos($o->order_number, '-');
            $s = $pos !== false ? (int) substr($o->order_number, $pos + 1) : 0;
            $orderSeqs[$y][] = $s;
        }

        return view('orders.create', compact('customers', 'products', 'productCatalog', 'nextOrderNumber', 'orderSeqs'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'customer_name' => 'required|string|max:255|exists:customers,company_name',
            'order_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
            'items' => 'array',
            'items.*.product_name' => 'required|string|max:255',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
        ]);

        $customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

        $order = Order::create([
            'customer_id' => $customer->id,
            'order_date' => $request->order_date,
            'total' => $request->total,
            'status' => $request->status,
        ]);

        // If user selected a specific missing order_number, assign it (directly, bypassing mass-assignment)
        if ($request->filled('order_number')) {
            $order->order_number = $request->order_number;
            $order->saveQuietly();
        }

        // Create items
        if ($request->has('items')) {
            foreach ($request->items as $itemData) {
                $identifier = trim((string) ($itemData['product_name'] ?? ''));
                $product = Product::where('name', $identifier)
                    ->orWhere('sku', $identifier)
                    ->orWhere('barcode', $identifier)
                    ->first();

                if (!$product) {
                    $serial = ProductSerial::where('serial_number', $identifier)
                        ->with('product')
                        ->first();
                    if ($serial && $serial->product) {
                        $product = $serial->product;
                    }
                }

                if (!$product) {
                    $product = Product::firstOrCreate(
                        ['name' => $identifier],
                        [
                            'sku' => $itemData['sku'] ?? null,
                            'barcode' => $itemData['barcode'] ?? null,
                            'selling_price' => $itemData['price'],
                            'vat_rate' => $itemData['vat_rate'] ?? 22.00,
                            'description' => $itemData['description'] ?? null,
                        ]
                    );
                }

                $itemData['product_id'] = $product->id;
                $resolvedName = (string) ($product->name ?? $identifier);
                $itemData['nameproduct'] = function_exists('mb_substr')
                    ? mb_substr($resolvedName, 0, 100)
                    : substr($resolvedName, 0, 100);
                $itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
                $itemData['description'] = $itemData['description'] ?? $product->description ?? null;
                $itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
                $itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;
                unset($itemData['product_name']);

                $order->items()->create($itemData);
            }
        }

        return redirect()->route('orders.index')->with('success', 'Ordine creato con successo.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $order = Order::with('customer', 'items.product', 'invoice')->findOrFail($id);

        $ddts = Ddt::query()
            ->where('order_id', $order->id)
            ->orWhereHas('items.orderItem', function ($q) use ($order) {
                $q->where('order_id', $order->id);
            })
            ->orderByDesc('ddt_date')
            ->get()
            ->unique('id')
            ->values();

        return view('orders.show', compact('order', 'ddts'));
    }

    public function storeDdt(Request $request, Order $order, CreateDdtFromOrder $service)
    {
        $request->validate([
            'ddt_date' => 'nullable|date',
            'notes' => 'nullable|string',
            'ship' => 'array',
        ]);

        $ship = $request->input('ship', []);

        // Basic numeric validation per field (allow 0 to skip)
        foreach ($ship as $orderItemId => $qty) {
            if ($qty === null || $qty === '') {
                continue;
            }
            if (!is_numeric($qty) || (int) $qty < 0) {
                throw ValidationException::withMessages([
                    'ship' => 'Le quantità da spedire devono essere numeriche e >= 0.'
                ]);
            }
        }

        $ddt = $service->execute($order, is_array($ship) ? $ship : [], [
            'ddt_date' => $request->input('ddt_date', now()),
            'notes' => $request->input('notes'),
            'status' => 'draft',
        ]);

        return redirect()->route('ddts.show', $ddt)->with('success', 'DDT creato correttamente dall\'ordine.');
    }

    public function storeInvoice(Request $request, Order $order, CreateInvoiceFromOrder $service)
    {
        $request->validate([
            'invoice_date' => 'nullable|date',
        ]);

        // For now invoice_date is always now() in service; keep validation for future extension
        $invoice = $service->execute($order, [
            'create_ddt' => true,
            'ddt_attributes' => [
                'ddt_date' => now(),
                'status' => 'draft',
            ],
        ]);

        return redirect()->route('invoices.show', $invoice)->with('success', 'Fattura creata correttamente dall\'ordine (con DDT automatico).');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $order = Order::with('customer', 'items.product')->findOrFail($id);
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
        // Compute next order number for the order's year, excluding this order
        $orderYear = $order->order_date ? \Carbon\Carbon::parse($order->order_date)->year : now()->year;

        $seqs = Order::whereYear('order_date', $orderYear)
            ->where('id', '!=', $order->id)
            ->pluck('order_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos($num, '-');
                return $pos !== false ? (int) substr($num, $pos + 1) : 0;
            })->toArray();

        $seq = 1;
        while (in_array($seq, $seqs, true)) {
            $seq++;
        }

        $year = $orderYear;
        $nextOrderNumber = sprintf('ORD%d-%06d', $year, $seq);

        // prepare order sequences per year for client-side preview (excluding this order handled above)
        $orders = Order::whereNotNull('order_number')->get(['order_number', 'order_date']);
        $orderSeqs = [];
        foreach ($orders as $o) {
            $y = $o->order_date ? \Carbon\Carbon::parse($o->order_date)->year : now()->year;
            $pos = strrpos($o->order_number, '-');
            $s = $pos !== false ? (int) substr($o->order_number, $pos + 1) : 0;
            if ($o->id != $order->id) {
                $orderSeqs[$y][] = $s;
            }
        }

        return view('orders.edit', compact('order', 'customers', 'products', 'productCatalog', 'nextOrderNumber', 'orderSeqs'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $request->validate([
            'customer_name' => 'required|string|max:255|exists:customers,company_name',
            'order_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
            'items' => 'array',
            'items.*.product_name' => 'required|string|max:255',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|integer|min:1',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
        ]);

        $customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

        $order = Order::findOrFail($id);
        $order->update([
            'customer_id' => $customer->id,
            'order_date' => $request->order_date,
            'total' => $request->total,
            'status' => $request->status,
        ]);

        // allow setting order_number manually when selecting from gaps
        if ($request->filled('order_number')) {
            $order->order_number = $request->order_number;
            $order->saveQuietly();
        }

        // Delete existing items
        $order->items()->delete();

        // Create new items
        if ($request->has('items')) {
            foreach ($request->items as $itemData) {
                $identifier = trim((string) ($itemData['product_name'] ?? ''));
                $product = Product::where('name', $identifier)
                    ->orWhere('sku', $identifier)
                    ->orWhere('barcode', $identifier)
                    ->first();

                if (!$product) {
                    $serial = ProductSerial::where('serial_number', $identifier)
                        ->with('product')
                        ->first();
                    if ($serial && $serial->product) {
                        $product = $serial->product;
                    }
                }

                if (!$product) {
                    $product = Product::firstOrCreate(
                        ['name' => $identifier],
                        [
                            'sku' => $itemData['sku'] ?? null,
                            'barcode' => $itemData['barcode'] ?? null,
                            'selling_price' => $itemData['price'],
                            'vat_rate' => $itemData['vat_rate'] ?? 22.00,
                            'description' => $itemData['description'] ?? null,
                        ]
                    );
                }

                $itemData['product_id'] = $product->id;
                $resolvedName = (string) ($product->name ?? $identifier);
                $itemData['nameproduct'] = function_exists('mb_substr')
                    ? mb_substr($resolvedName, 0, 100)
                    : substr($resolvedName, 0, 100);
                $itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
                $itemData['description'] = $itemData['description'] ?? $product->description ?? null;
                $itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
                $itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;
                unset($itemData['product_name']);

                $order->items()->create($itemData);
            }
        }

        return redirect()->route('orders.index')->with('success', 'Ordine aggiornato con successo.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $order = Order::findOrFail($id);
        $order->delete();

        return redirect()->route('orders.index')->with('success', 'Ordine eliminato con successo.');
    }

    /**
     * Genera e restituisce il PDF per l'ordine.
     */
    public function pdf(string $id)
    {
        $order = Order::with('customer', 'items.product')->findOrFail($id);

        $companyData = $this->companyService->getCompanyDataForPdf();

        $pdf = PDF::loadView('orders.pdf', compact('order', 'companyData'))
            ->setPaper('a4', 'portrait');

        $filename = 'ordine_' . ($order->order_number ?: $order->id) . '.pdf';
        return $pdf->stream($filename);
    }
}
