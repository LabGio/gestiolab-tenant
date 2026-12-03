<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Ddt;
use App\Services\CreateDdtFromOrder;
use App\Services\CreateInvoiceFromOrder;
use App\Models\Customer;
use App\Models\Product;
use App\Services\CompanyService;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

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
                $query->leftJoin('subjects as customers', 'orders.customer_id', '=', 'customers.id')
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
        return view('orders.create', compact('customers', 'products', 'productCatalog'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
            'order_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|in:draft,pending,processing,shipped,delivered',
            'items' => 'array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.001|regex:/^\d+(\.\d{1,3})?$/',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
        ]);

        $customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

        DB::transaction(function () use ($request, $customer) {
            $order = Order::create([
                'customer_id' => $customer->id,
                'order_date' => $request->order_date,
                'total' => $request->total,
                'status' => $request->status,
            ]);

            // Create items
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

                    $order->items()->create($itemData);
                }
            }

        });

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
            if (!is_numeric($qty) || (float) $qty < 0 || !preg_match('/^\d+(\.\d{1,3})?$/', (string) $qty)) {
                throw ValidationException::withMessages([
                    'ship' => 'Le quantità da spedire devono essere numeriche, >= 0 e con massimo 3 decimali.'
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
        return view('orders.edit', compact('order', 'customers', 'products', 'productCatalog'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $request->validate([
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
            'order_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|in:draft,pending,processing,shipped,delivered',
            'items' => 'array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.quantity' => 'required|numeric|min:0.001|regex:/^\d+(\.\d{1,3})?$/',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
        ]);

        $customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

        $order = Order::findOrFail($id);
        DB::transaction(function () use ($request, $customer, $order) {
            $order->update([
                'customer_id' => $customer->id,
                'order_date' => $request->order_date,
                'total' => $request->total,
                'status' => $request->status,
            ]);

            // Delete existing items
            $order->items()->delete();

            // Create new items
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

                    $order->items()->create($itemData);
                }
            }

        });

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
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait');

        $filename = 'ordine_' . ($order->order_number ?: $order->id) . '.pdf';
        return $pdf->stream($filename);
    }

}
