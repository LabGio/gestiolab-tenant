<?php

namespace App\Http\Controllers;

use App\Support\PolymorphicDeleteConstraint;
use Illuminate\Database\QueryException;
use App\Mail\DdtPdfMail;
use App\Models\Address;
use App\Models\Customer;
use App\Models\Ddt;
use App\Models\DdtFreightType;
use App\Models\DdtGoodsAppearance;
use App\Models\DdtReason;
use App\Models\DdtTransportationMethod;
use App\Models\InboundDdt;
use App\Models\Order;
use App\Models\ProcessingType;
use App\Models\Product;
use App\Services\CompanyService;
use App\Services\ContoTerziService;
use App\Services\CreateDdtFromOrders;
use App\Services\InventoryStockService;
use App\Services\ProductSerialDdtLinker;
use Barryvdh\DomPDF\Facade\Pdf as PDF;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DdtController extends Controller
{
    private CompanyService $companyService;

    private ContoTerziService $contoTerziService;

    private ProductSerialDdtLinker $productSerialDdtLinker;

    private InventoryStockService $inventoryStockService;

    public function __construct(
        CompanyService $companyService,
        ContoTerziService $contoTerziService,
        ProductSerialDdtLinker $productSerialDdtLinker,
        InventoryStockService $inventoryStockService
    ) {
        $this->middleware('auth');
        $this->companyService = $companyService;
        $this->contoTerziService = $contoTerziService;
        $this->productSerialDdtLinker = $productSerialDdtLinker;
        $this->inventoryStockService = $inventoryStockService;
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
                    ->when(! empty($matchingStatusCodes), function ($qs) use ($matchingStatusCodes) {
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
                $query->leftJoin('subjects as customers', 'ddts.customer_id', '=', 'customers.id')
                    ->select('ddts.*')
                    ->orderBy('customers.company_name', $direction);
            } else {
                $query->orderBy($sort, $direction);
            }
        }

        $ddts = $query->with('customer', 'principalCustomer')->paginate($perPage)->appends(request()->query());

        return view('ddts.index', compact('ddts'));
    }

    public function create()
    {
        $customers = Customer::all();
        $products = Product::with(['serials:id,product_id,serial_number,status,invoice_id,invoice_item_id'])->get();

        $productCatalog = $this->buildProductCatalog($products);

        $year = now()->year;

        $seqs = Ddt::whereYear('ddt_date', $year)
            ->pluck('ddt_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos($num, '-');

                return $pos !== false ? (int) substr($num, $pos + 1) : 0;
            })->toArray();

        $nextDdtNumber = $this->nextDdtNumberForYear($year, $seqs);
        $ddtNumberingConfig = [
            'start_year' => config('accounting.document_numbering.start_year'),
            'ddt_start' => (int) config('accounting.document_numbering.ddt_start', 1),
        ];

        $ddts = Ddt::whereNotNull('ddt_number')->get(['ddt_number', 'ddt_date']);
        $ddtSeqs = [];
        foreach ($ddts as $d) {
            $y = $d->ddt_date ? \Carbon\Carbon::parse($d->ddt_date)->year : now()->year;
            $pos = strrpos($d->ddt_number, '-');
            $s = $pos !== false ? (int) substr($d->ddt_number, $pos + 1) : 0;
            $ddtSeqs[$y][] = $s;
        }

        $principalCustomers = Customer::query()
            ->when((bool) app(\App\Services\TenantFeatures::class)->enabled('third_party'), function ($query) {
                $query->where('is_third_party_principal', true);
            }, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->orderBy('company_name')
            ->get();

        $openInboundDdts = InboundDdt::query()
            ->with('principalCustomer')
            ->when((bool) app(\App\Services\TenantFeatures::class)->enabled('third_party'), function ($query) {
                $query->open();
            }, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->orderByDesc('document_date')
            ->get();

        $processingTypes = ProcessingType::query()->where('is_active', true)->orderBy('name')->get();

        $goodsAppearanceOptions = DdtGoodsAppearance::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->values();
        $defaultGoodsAppearance = DdtGoodsAppearance::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->value('name');
        $transportationMethodOptions = DdtTransportationMethod::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->values();
        $defaultTransportationMethod = DdtTransportationMethod::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->value('name');
        $freightTypeOptions = DdtFreightType::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->values();
        $defaultFreightType = DdtFreightType::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->value('name');
        $reasonOptions = DdtReason::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->values();
        $defaultReason = DdtReason::query()
            ->where('is_active', true)
            ->where('is_default', true)
            ->value('name');

        return view('ddts.create', compact('customers', 'products', 'productCatalog', 'nextDdtNumber', 'ddtSeqs', 'principalCustomers', 'openInboundDdts', 'processingTypes', 'ddtNumberingConfig', 'goodsAppearanceOptions', 'transportationMethodOptions', 'freightTypeOptions', 'reasonOptions', 'defaultGoodsAppearance', 'defaultTransportationMethod', 'defaultFreightType', 'defaultReason'));
    }

    public function customerShippingAddresses(Request $request)
    {
        $data = $request->validate([
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
        ]);

        $customer = Customer::where('company_name', $data['customer_name'])->firstOrFail();

        $addresses = Address::query()
            ->where('customer_id', $customer->id)
            ->ofType('SHIPPING')
            ->orderByDesc('is_default')
            ->orderBy('address_id')
            ->get();

        $formatted = $addresses->map(function (Address $a) {
            $street = trim(($a->street ?? '').(empty($a->street_number) ? '' : ' '.$a->street_number));
            $cityLine = trim(($a->zip_code ?? '').' '.($a->city ?? ''));
            if (! empty($a->province)) {
                $cityLine = trim($cityLine.' ('.strtoupper((string) $a->province).')');
            }

            $parts = array_values(array_filter([
                $a->recipient_name ? (string) $a->recipient_name : null,
                $street,
                $a->additional_info ? (string) $a->additional_info : null,
                $cityLine,
                (! empty($a->country_code) && strtoupper((string) $a->country_code) !== 'IT') ? strtoupper((string) $a->country_code) : null,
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
        $validated = $request->validate([
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
            'shipping_address_id' => 'nullable|integer|exists:addresses,address_id',
            'ddt_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
            'packages_count' => 'nullable|integer|min:0',
            'goods_appearance' => 'nullable|string|max:255|exists:ddt_goods_appearances,name',
            'transportation_method' => 'nullable|string|max:255|exists:ddt_transportation_methods,name',
            'freight_type' => 'nullable|string|max:255|exists:ddt_freight_types,name',
            'reason' => 'nullable|string|max:255|exists:ddt_reasons,name',
            'driver_signature' => 'nullable|string|max:255',
            'recipient_signature' => 'nullable|string|max:255',
            'driver_signature_data' => 'nullable|string',
            'recipient_signature_data' => 'nullable|string',
            'ddt_type' => 'nullable|in:normal,third_party_outbound',
            'inbound_ddt_id' => 'nullable|integer|exists:inbound_ddts,id',
            'principal_customer_id' => 'nullable|integer|exists:subjects,id',
            'items' => 'array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.serial_ids' => 'nullable|array',
            'items.*.serial_ids.*' => 'integer|exists:product_serials,id',
            'items.*.quantity' => 'required|numeric|min:0.001|regex:/^\d+(\.\d{1,3})?$/',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
            'items.*.processing_type' => 'nullable|string|max:255',
            'items.*.processing_type_id' => 'nullable|integer|exists:processing_types,id',
            'items.*.third_party_price_list_id' => 'nullable|integer|exists:third_party_price_lists,id',
            'items.*.price_manually_overridden' => 'nullable|boolean',
        ]);

        $this->validateSerialSelections((array) ($validated['items'] ?? []));

        $customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

        $shippingAddressId = $request->filled('shipping_address_id') ? (int) $request->shipping_address_id : null;
        if ($shippingAddressId) {
            $valid = Address::query()
                ->where('address_id', $shippingAddressId)
                ->where('customer_id', $customer->id)
                ->ofType('SHIPPING')
                ->exists();

            if (! $valid) {
                throw ValidationException::withMessages([
                    'shipping_address_id' => 'Indirizzo di spedizione non valido per il cliente selezionato.',
                ]);
            }
        }

        $thirdPartyEnabled = (bool) app(\App\Services\TenantFeatures::class)->enabled('third_party');
        $ddtType = $request->input('ddt_type', 'normal');

        if (! $thirdPartyEnabled && $ddtType === 'third_party_outbound') {
            throw ValidationException::withMessages([
                'ddt_type' => 'La gestione conto terzi è disattivata.',
            ]);
        }

        if ($thirdPartyEnabled && $ddtType === 'third_party_outbound') {
            $request->validate([
                'inbound_ddt_id' => 'required|integer|exists:inbound_ddts,id',
                'principal_customer_id' => 'required|integer|exists:subjects,id',
            ]);

            $rows = collect((array) $request->items)->map(function ($item) {
                return [
                    'product_id' => (int) ($item['product_id'] ?? 0),
                    'quantity' => (float) ($item['quantity'] ?? 0),
                    'price' => $item['price'] ?? null,
                    'processing_type_id' => isset($item['processing_type_id']) ? (int) $item['processing_type_id'] : null,
                    'processing_type' => $item['processing_type'] ?? null,
                    'description' => $item['description'] ?? null,
                    'sku' => $item['sku'] ?? null,
                    'barcode' => $item['barcode'] ?? null,
                    'vat_rate' => $item['vat_rate'] ?? null,
                ];
            })->values()->all();

            $ddt = $this->contoTerziService->registraScarico(
                (int) $request->inbound_ddt_id,
                (int) $customer->id,
                $request->ddt_date,
                $rows,
                [
                    'status' => $request->status,
                    'notes' => $request->notes ?? null,
                    'shipping_address_id' => $shippingAddressId,
                    'packages_count' => $request->filled('packages_count') ? (int) $request->packages_count : null,
                    'goods_appearance' => $request->goods_appearance ?? null,
                    'transportation_method' => $request->transportation_method ?? null,
                    'freight_type' => $request->freight_type ?? null,
                    'reason' => $request->reason ?? null,
                    'driver_signature' => $request->driver_signature ?? null,
                    'recipient_signature' => $request->recipient_signature ?? null,
                ],
                false
            );

            if ($request->filled('ddt_number')) {
                $ddt->ddt_number = $request->ddt_number;
                $ddt->saveQuietly();
            }

            $this->applySignatureImages($ddt, $request, false);

            return redirect()->route('ddts.index')->with('success', 'DDT scarico conto terzi creato con successo.');
        }

        $ddt = null;

        DB::transaction(function () use ($request, $customer, $shippingAddressId, $ddtType, &$ddt) {
            $ddt = Ddt::create([
                'customer_id' => $customer->id,
                'shipping_address_id' => $shippingAddressId,
                'ddt_date' => $request->ddt_date,
                'total' => $request->total,
                'status' => $request->status,
                'packages_count' => $request->filled('packages_count') ? (int) $request->packages_count : null,
                'goods_appearance' => $request->goods_appearance ?? null,
                'transportation_method' => $request->transportation_method ?? null,
                'freight_type' => $request->freight_type ?? null,
                'reason' => $request->reason ?? null,
                'driver_signature' => $request->driver_signature ?? null,
                'recipient_signature' => $request->recipient_signature ?? null,
                'ddt_type' => $ddtType,
                'inbound_ddt_id' => $request->filled('inbound_ddt_id') ? (int) $request->inbound_ddt_id : null,
                'principal_customer_id' => $request->filled('principal_customer_id') ? (int) $request->principal_customer_id : null,
                'notes' => $request->notes ?? null,
            ]);

            if ($request->filled('ddt_number')) {
                $ddt->ddt_number = $request->ddt_number;
                $ddt->saveQuietly();
            }

            $this->applySignatureImages($ddt, $request, false);

            $serialIdsByDdtItemId = [];

            foreach ((array) $request->items as $itemData) {
                $product = Product::findOrFail((int) $itemData['product_id']);
                $serialIds = collect($itemData['serial_ids'] ?? [])->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
                unset($itemData['serial_ids']);

                $resolvedName = (string) ($product->name ?? '');
                $itemData['nameproduct'] = function_exists('mb_substr')
                    ? mb_substr($resolvedName, 0, 100)
                    : substr($resolvedName, 0, 100);
                $itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
                $itemData['nature_id'] = (float) ($itemData['vat_rate'] ?? 0) === 0.0
                    ? ((int) ($itemData['nature_id'] ?? $product->nature_id ?? 0) ?: null)
                    : null;
                $itemData['description'] = $itemData['description'] ?? $product->description ?? null;
                $itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
                $itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;
                $itemData['processing_type'] = $itemData['processing_type'] ?? null;
                $itemData['processing_type_id'] = $itemData['processing_type_id'] ?? null;
                $itemData['third_party_price_list_id'] = $itemData['third_party_price_list_id'] ?? null;
                $itemData['price_manually_overridden'] = (bool) ($itemData['price_manually_overridden'] ?? false);

                $ddtItem = $ddt->items()->create($itemData);
                $serialIdsByDdtItemId[$ddtItem->id] = $serialIds;
            }

            $this->productSerialDdtLinker->syncForDdt($ddt, $serialIdsByDdtItemId);
            $this->inventoryStockService->syncDeliveredDdt($ddt, $request->user()?->id);
        });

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
            'principalCustomer',
            'inboundDdt',
            'shippingAddress',
            'items.product',
            'items.serials',
            'items.thirdPartyPriceList',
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
        $ddt = Ddt::with('customer', 'principalCustomer', 'inboundDdt', 'items.product', 'items.processingTypeModel', 'items.serials')->findOrFail($id);
        $ddt->assertWritable();
        if (! empty($ddt->invoice_id)) {
            abort(403, 'DDT già fatturato: modifica non consentita.');
        }
        $customers = Customer::all();
        $products = Product::with(['serials:id,product_id,serial_number,status,invoice_id,invoice_item_id'])->get();
        $principalCustomers = Customer::query()
            ->when((bool) app(\App\Services\TenantFeatures::class)->enabled('third_party'), function ($query) {
                $query->where('is_third_party_principal', true);
            }, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->orderBy('company_name')
            ->get();
        $openInboundDdts = InboundDdt::query()
            ->with('principalCustomer')
            ->when((bool) app(\App\Services\TenantFeatures::class)->enabled('third_party'), function ($query) {
                $query->open();
            }, function ($query) {
                $query->whereRaw('1 = 0');
            })
            ->orderByDesc('document_date')
            ->get();
        $processingTypes = ProcessingType::query()->where('is_active', true)->orderBy('name')->get();

        $goodsAppearanceOptions = DdtGoodsAppearance::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->values();
        $transportationMethodOptions = DdtTransportationMethod::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->values();
        $freightTypeOptions = DdtFreightType::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->values();
        $reasonOptions = DdtReason::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->pluck('name')
            ->values();

        $productCatalog = $this->buildProductCatalog($products);

        $ddtYear = $ddt->ddt_date ? \Carbon\Carbon::parse($ddt->ddt_date)->year : now()->year;

        $seqs = Ddt::whereYear('ddt_date', $ddtYear)
            ->where('id', '!=', $ddt->id)
            ->pluck('ddt_number')
            ->filter()
            ->map(function ($num) {
                $pos = strrpos($num, '-');

                return $pos !== false ? (int) substr($num, $pos + 1) : 0;
            })->toArray();

        $year = $ddtYear;
        $nextDdtNumber = $this->nextDdtNumberForYear($year, $seqs);
        $ddtNumberingConfig = [
            'start_year' => config('accounting.document_numbering.start_year'),
            'ddt_start' => (int) config('accounting.document_numbering.ddt_start', 1),
        ];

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

        return view('ddts.edit', compact('ddt', 'customers', 'products', 'productCatalog', 'nextDdtNumber', 'ddtSeqs', 'principalCustomers', 'openInboundDdts', 'processingTypes', 'ddtNumberingConfig', 'goodsAppearanceOptions', 'transportationMethodOptions', 'freightTypeOptions', 'reasonOptions'));
    }

    public function editSignatures(string $id)
    {
        $ddt = Ddt::with('customer', 'shippingAddress')->findOrFail($id);
        $ddt->assertWritable();
        if (! empty($ddt->invoice_id)) {
            abort(403, 'DDT già fatturato: modifica firme non consentita.');
        }

        return view('ddts.signatures', compact('ddt'));
    }

    public function updateSignatures(Request $request, string $id)
    {
        $ddt = Ddt::findOrFail($id);
        $ddt->assertWritable();
        if (! empty($ddt->invoice_id)) {
            abort(403, 'DDT già fatturato: modifica firme non consentita.');
        }

        $request->validate([
            'driver_signature' => 'nullable|string|max:255',
            'recipient_signature' => 'nullable|string|max:255',
            'driver_signature_data' => 'nullable|string',
            'recipient_signature_data' => 'nullable|string',
            'driver_signature_clear' => 'nullable|boolean',
            'recipient_signature_clear' => 'nullable|boolean',
        ]);

        $ddt->driver_signature = $request->input('driver_signature');
        $ddt->recipient_signature = $request->input('recipient_signature');
        $ddt->saveQuietly();

        $this->applySignatureImages($ddt, $request, true);

        return redirect()
            ->route('ddts.signatures.edit', $ddt)
            ->with('success', 'Firme DDT aggiornate con successo.');
    }

    public function showSignatureImage(string $id, string $kind)
    {
        $ddt = Ddt::findOrFail($id);

        $path = match ($kind) {
            'driver' => $ddt->driver_signature_path,
            'recipient' => $ddt->recipient_signature_path,
            default => abort(404),
        };

        abort_if(empty($path), 404);

        $relativePath = ltrim((string) $path, '/');
        $disk = Storage::disk('signatures');

        abort_unless($disk->exists($relativePath), 404);

        return response()->file($disk->path($relativePath), [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function update(Request $request, string $id)
    {
        $ddt = Ddt::findOrFail($id);
        $ddt->assertWritable();
        if (! empty($ddt->invoice_id)) {
            abort(403, 'DDT già fatturato: modifica non consentita.');
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|max:255|exists:subjects,company_name',
            'shipping_address_id' => 'nullable|integer|exists:addresses,address_id',
            'ddt_date' => 'required|date',
            'total' => 'required|numeric|min:0',
            'status' => 'required|string|max:255',
            'packages_count' => 'nullable|integer|min:0',
            'goods_appearance' => 'nullable|string|max:255|exists:ddt_goods_appearances,name',
            'transportation_method' => 'nullable|string|max:255|exists:ddt_transportation_methods,name',
            'freight_type' => 'nullable|string|max:255|exists:ddt_freight_types,name',
            'reason' => 'nullable|string|max:255|exists:ddt_reasons,name',
            'driver_signature' => 'nullable|string|max:255',
            'recipient_signature' => 'nullable|string|max:255',
            'driver_signature_data' => 'nullable|string',
            'recipient_signature_data' => 'nullable|string',
            'driver_signature_clear' => 'nullable|boolean',
            'recipient_signature_clear' => 'nullable|boolean',
            'ddt_type' => 'nullable|in:normal,third_party_outbound',
            'inbound_ddt_id' => 'nullable|integer|exists:inbound_ddts,id',
            'principal_customer_id' => 'nullable|integer|exists:subjects,id',
            'items' => 'array',
            'items.*.product_id' => 'required|integer|exists:products,id',
            'items.*.description' => 'nullable|string|max:1000',
            'items.*.sku' => 'nullable|string|max:255',
            'items.*.barcode' => 'nullable|string|max:255',
            'items.*.serial_ids' => 'nullable|array',
            'items.*.serial_ids.*' => 'integer|exists:product_serials,id',
            'items.*.quantity' => 'required|numeric|min:0.001|regex:/^\d+(\.\d{1,3})?$/',
            'items.*.price' => 'required|numeric|min:0',
            'items.*.vat_rate' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'required|numeric|min:0',
            'items.*.processing_type' => 'nullable|string|max:255',
            'items.*.processing_type_id' => 'nullable|integer|exists:processing_types,id',
            'items.*.third_party_price_list_id' => 'nullable|integer|exists:third_party_price_lists,id',
            'items.*.price_manually_overridden' => 'nullable|boolean',
        ]);

        $this->validateSerialSelections((array) ($validated['items'] ?? []));

        $customer = Customer::where('company_name', $request->customer_name)->firstOrFail();

        $shippingAddressId = $request->filled('shipping_address_id') ? (int) $request->shipping_address_id : null;
        if ($shippingAddressId) {
            $valid = Address::query()
                ->where('address_id', $shippingAddressId)
                ->where('customer_id', $customer->id)
                ->ofType('SHIPPING')
                ->exists();

            if (! $valid) {
                throw ValidationException::withMessages([
                    'shipping_address_id' => 'Indirizzo di spedizione non valido per il cliente selezionato.',
                ]);
            }
        }

        $thirdPartyEnabled = (bool) app(\App\Services\TenantFeatures::class)->enabled('third_party');
        $ddtType = $request->input('ddt_type', 'normal');

        if (! $thirdPartyEnabled && $ddtType === 'third_party_outbound') {
            throw ValidationException::withMessages([
                'ddt_type' => 'La gestione conto terzi è disattivata.',
            ]);
        }

        if ($thirdPartyEnabled && $ddtType === 'third_party_outbound') {
            $request->validate([
                'inbound_ddt_id' => 'required|integer|exists:inbound_ddts,id',
                'principal_customer_id' => 'required|integer|exists:subjects,id',
            ]);
        }

        DB::transaction(function () use ($request, $customer, $shippingAddressId, $ddtType, $ddt) {
            $oldSerialIds = $ddt->items()
                ->with('serials:id')
                ->get()
                ->flatMap(fn ($item) => $item->serials->pluck('id'))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            $ddt->update([
                'customer_id' => $customer->id,
                'shipping_address_id' => $shippingAddressId,
                'ddt_date' => $request->ddt_date,
                'total' => $request->total,
                'status' => $request->status,
                'packages_count' => $request->filled('packages_count') ? (int) $request->packages_count : null,
                'goods_appearance' => $request->goods_appearance ?? null,
                'transportation_method' => $request->transportation_method ?? null,
                'freight_type' => $request->freight_type ?? null,
                'reason' => $request->reason ?? null,
                'driver_signature' => $request->driver_signature ?? null,
                'recipient_signature' => $request->recipient_signature ?? null,
                'ddt_type' => $ddtType,
                'inbound_ddt_id' => $request->filled('inbound_ddt_id') ? (int) $request->inbound_ddt_id : null,
                'principal_customer_id' => $request->filled('principal_customer_id') ? (int) $request->principal_customer_id : null,
                'notes' => $request->notes ?? null,
            ]);

            if ($request->filled('ddt_number')) {
                $ddt->ddt_number = $request->ddt_number;
                $ddt->saveQuietly();
            }

            $this->applySignatureImages($ddt, $request, true);

            $ddt->items()->delete();

            $serialIdsByDdtItemId = [];
            foreach ((array) $request->items as $itemData) {
                $product = Product::findOrFail((int) $itemData['product_id']);
                $serialIds = collect($itemData['serial_ids'] ?? [])->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
                unset($itemData['serial_ids']);

                $resolvedName = (string) ($product->name ?? '');
                $itemData['nameproduct'] = function_exists('mb_substr')
                    ? mb_substr($resolvedName, 0, 100)
                    : substr($resolvedName, 0, 100);
                $itemData['vat_rate'] = $itemData['vat_rate'] ?? $product->vat_rate ?? 0;
                $itemData['nature_id'] = (float) ($itemData['vat_rate'] ?? 0) === 0.0
                    ? ((int) ($itemData['nature_id'] ?? $product->nature_id ?? 0) ?: null)
                    : null;
                $itemData['description'] = $itemData['description'] ?? $product->description ?? null;
                $itemData['sku'] = $itemData['sku'] ?? $product->sku ?? null;
                $itemData['barcode'] = $itemData['barcode'] ?? $product->barcode ?? null;
                $itemData['processing_type'] = $itemData['processing_type'] ?? null;
                $itemData['processing_type_id'] = $itemData['processing_type_id'] ?? null;
                $itemData['third_party_price_list_id'] = $itemData['third_party_price_list_id'] ?? null;
                $itemData['price_manually_overridden'] = (bool) ($itemData['price_manually_overridden'] ?? false);

                $ddtItem = $ddt->items()->create($itemData);
                $serialIdsByDdtItemId[$ddtItem->id] = $serialIds;
            }

            $this->productSerialDdtLinker->syncForDdt($ddt, $serialIdsByDdtItemId, $oldSerialIds);
            $this->inventoryStockService->syncDeliveredDdt($ddt, $request->user()?->id);
        });

        if ($ddtType === 'third_party_outbound' && $ddt->inbound_ddt_id) {
            $this->contoTerziService->aggiornaStatoCaricoSeCompletato((int) $ddt->inbound_ddt_id);
        }

        return redirect()->route('ddts.index')->with('success', 'DDT aggiornato con successo.');
    }

    public function destroy(string $id)
    {
        $ddt = Ddt::findOrFail($id);
        $ddt->assertWritable();
        if (! empty($ddt->invoice_id)) {
            abort(403, 'DDT già fatturato: eliminazione non consentita.');
        }

        $serialIds = $ddt->items()
            ->with('serials:id')
            ->get()
            ->flatMap(fn ($item) => $item->serials->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        try {
            DB::transaction(function () use ($ddt) {
                $this->inventoryStockService->syncDeliveredDdt($ddt, request()->user()?->id, false);
                $ddt->delete();
            });
        } catch (QueryException $exception) {
            if (!PolymorphicDeleteConstraint::matches($exception, ['work_orders.work_orderable.ddt'])) {
                throw $exception;
            }

            return back()->with('error', 'DDT collegato a una WorkOrder: eliminazione non consentita.');
        }
        $this->productSerialDdtLinker->refreshSerialStatuses($serialIds, $ddt->getConnectionName());

        return redirect()->route('ddts.index')->with('success', 'DDT eliminato con successo.');
    }

    public function pdf(string $id)
    {
        $ddt = Ddt::with('customer', 'shippingAddress', 'items.product', 'items.serials', 'workOrder.signature', 'workOrder.timeEntries')->findOrFail($id);

        $companyData = $this->companyService->getCompanyDataForPdf();

        $pdf = PDF::loadView('ddts.pdf', compact('ddt', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait');

        $filename = 'ddt_'.($ddt->ddt_number ?: $ddt->id).'.pdf';

        return $pdf->stream($filename);
    }

    public function sendPdfEmail(string $id)
    {
        $ddt = Ddt::with('customer', 'shippingAddress', 'items.product', 'items.serials', 'workOrder.signature', 'workOrder.timeEntries')->findOrFail($id);
        $ddt->assertWritable();

        $email = trim((string) ($ddt->customer?->email ?? ''));
        if ($email === '') {
            return redirect()->back()->with('error', 'Impossibile inviare: il cliente non ha un indirizzo email.');
        }

        $companyData = $this->companyService->getCompanyDataForPdf();

        $pdf = PDF::loadView('ddts.pdf', compact('ddt', 'companyData'))
            ->setOption('enable_php', true)
            ->setPaper('a4', 'portrait');

        $filename = 'ddt_'.($ddt->ddt_number ?: $ddt->id).'.pdf';

        try {
            $pdfContent = $pdf->output();

            Mail::to($email)->send(new DdtPdfMail(
                ddt: $ddt,
                pdfContent: $pdfContent,
                filename: $filename,
            ));
        } catch (\Throwable $e) {
            Log::warning('Impossibile inviare DDT via email', [
                'ddt_id' => $ddt->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()->with('error', 'Invio email non riuscito. Controlla la configurazione mail e riprova.');
        }

        return redirect()->back()->with('success', 'DDT inviato via email a '.$email.'.');
    }

    private function ddtBaseSequenceForYear(int $year): int
    {
        $startYear = config('accounting.document_numbering.start_year');
        $isConfiguredYear = is_numeric($startYear) && (int) $startYear === $year;

        if (! $isConfiguredYear) {
            return 1;
        }

        return max(1, (int) config('accounting.document_numbering.ddt_start', 1));
    }

    private function nextDdtNumberForYear(int $year, array $seqs): string
    {
        $seq = $this->ddtBaseSequenceForYear($year);

        while (in_array($seq, $seqs, true)) {
            $seq++;
        }

        return sprintf('DDT%d-%06d', $year, $seq);
    }

    private function buildProductCatalog($products): array
    {
        return $products->map(function ($p) {
            return [
                'id' => $p->id,
                'sku' => $p->sku,
                'name' => $p->name,
                'barcode' => $p->barcode,
                'description' => $p->description,
                'selling_price' => $p->selling_price,
                'vat_rate' => $p->vat_rate,
                'serials' => $p->serials
                    ? $p->serials->map(fn ($serial) => [
                        'id' => $serial->id,
                        'serial_number' => $serial->serial_number,
                        'status' => $serial->status,
                        'invoice_id' => $serial->invoice_id,
                        'invoice_item_id' => $serial->invoice_item_id,
                    ])->values()->all()
                    : [],
            ];
        })->values()->all();
    }

    /**
     * @param  array<int,array<string,mixed>>  $items
     */
    private function validateSerialSelections(array $items): void
    {
        $productIds = collect($items)
            ->pluck('product_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($productIds->isEmpty()) {
            return;
        }

        $trackedProducts = Product::query()
            ->withCount('serials')
            ->whereIn('id', $productIds->all())
            ->get(['id'])
            ->keyBy('id');

        $messages = [];

        foreach ($items as $index => $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            if ($productId <= 0) {
                continue;
            }

            $product = $trackedProducts->get($productId);
            $hasSerialTracking = $product && (int) ($product->serials_count ?? 0) > 0;

            if (! $hasSerialTracking) {
                continue;
            }

            $quantity = round((float) ($item['quantity'] ?? 0), 3);
            $selectedCount = collect($item['serial_ids'] ?? [])->filter(fn ($id) => $id !== null && $id !== '')->unique()->count();

            if (abs($quantity - round($quantity)) > 0.0001) {
                $messages["items.$index.quantity"] = 'I prodotti con serial number devono avere quantità intera.';
            }

            if ((int) round($quantity) !== $selectedCount) {
                $messages["items.$index.serial_ids"] = 'Seleziona un serial number per ogni pezzo spedito.';
            }
        }

        if (! empty($messages)) {
            throw ValidationException::withMessages($messages);
        }
    }

    private function applySignatureImages(Ddt $ddt, Request $request, bool $allowClear): void
    {
        $oldPaths = [];
        $newPaths = [];
        $saved = false;
        try {
            foreach (['driver', 'recipient'] as $kind) {
                $attribute = $kind.'_signature_path';
                $data = trim((string) $request->input($kind.'_signature_data', ''));
                if ($data !== '') {
                    $newPaths[] = $path = $this->storeSignatureDataUrl($data, $kind, $ddt->id, $ddt->tenant_id);
                    $oldPaths[] = $ddt->{$attribute};
                    $ddt->{$attribute} = $path;
                } elseif ($allowClear && $request->boolean($kind.'_signature_clear')) {
                    $oldPaths[] = $ddt->{$attribute};
                    $ddt->{$attribute} = null;
                }
            }

            if ($ddt->isDirty(['driver_signature_path', 'recipient_signature_path']) && ! $ddt->saveQuietly()) {
                throw new \RuntimeException('Impossibile salvare le firme del DDT.');
            }
            $saved = true;
        } finally {
            if (! $saved) {
                foreach ($newPaths as $path) {
                    $this->deleteSignaturePath($path);
                }
            }
        }

        foreach ($oldPaths as $path) {
            $this->deleteSignaturePath($path);
        }
    }

    private function storeSignatureDataUrl(string $dataUrl, string $kind, int $ddtId, int $tenantId): string
    {
        if (! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            throw ValidationException::withMessages([
                $kind.'_signature_data' => 'Firma non valida (atteso PNG).',
            ]);
        }

        $base64 = substr($dataUrl, strlen('data:image/png;base64,'));
        $binary = base64_decode($base64, true);

        if ($binary === false) {
            throw ValidationException::withMessages([
                $kind.'_signature_data' => 'Firma non valida (base64).',
            ]);
        }

        $fileName = 'ddt_'.$ddtId.'_'.$kind.'_'.now()->format('Ymd_His').'_'.Str::random(8).'.png';
        $path = 'tenant-'.$tenantId.'/ddt/'.$fileName;
        Storage::disk('signatures')->put($path, $binary);

        return $path;
    }

    private function deleteSignaturePath(?string $path): void
    {
        if (! empty($path)) {
            Storage::disk('signatures')->delete(ltrim((string) $path, '/'));
        }
    }
}
