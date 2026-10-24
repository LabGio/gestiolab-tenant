<?php

namespace App\Http\Controllers;

use App\Models\Nature;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ReceivedInvoice;
use App\Services\InventoryStockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $perPage = request('per_page', 10);
        $trashed = (bool) request('trashed', false);
        $search = request('search', null);
        $sort = request('sort', 'id');
        $direction = request('direction', 'asc') === 'desc' ? 'desc' : 'asc';

        $allowedSorts = ['id', 'name', 'selling_price', 'vat_rate', 'stock', 'created_at'];

        $query = $trashed ? Product::onlyTrashed() : Product::query();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('sku', 'like', "%{$search}%")
                  ->orWhere('barcode', 'like', "%{$search}%");
            });
        }

        if (in_array($sort, $allowedSorts, true)) {
            $query->orderBy($sort, $direction);
        }

        $products = $query->paginate($perPage)->appends(request()->query());

        return view('products.index', compact('products', 'trashed'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = $this->categoryTreeOptions();
        $natures = Nature::orderBy('nome')->get(['id', 'nome']);
        return view('products.create', compact('categories', 'natures'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request, InventoryStockService $inventory)
    {
        $messages = [
            'sku.regex' => 'Il codice interno può contenere solo lettere, numeri e trattini e non può superare ' . Product::SKU_MAX_LENGTH . ' caratteri.',
            'sku.max' => 'Il codice interno non può superare ' . Product::SKU_MAX_LENGTH . ' caratteri.',
        ];

        $attributes = [
            'sku' => 'codice interno',
            'stock' => 'disponibilità',
        ];

        $request->validate([
            'sku' => ['required', 'string', 'max:' . Product::SKU_MAX_LENGTH, 'regex:' . Product::SKU_PATTERN, 'unique:products,sku'],
            'barcode' => 'nullable|string|max:255|unique:products,barcode',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'cost_price' => 'nullable|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'vat_rate' => 'nullable|numeric|min:0|max:100',
            'nature_id' => [
                'nullable',
                'exists:nature,id',
                Rule::requiredIf(fn () => (float) $request->input('vat_rate', 0) === 0.0),
            ],
            'stock' => 'required|numeric|min:0|regex:/^\d+(\.\d{1,3})?$/',
            'minimum_stock' => 'nullable|numeric|min:0|regex:/^\d+(\.\d{1,3})?$/',
            'category_id' => 'nullable|exists:product_categories,id',
            'is_active' => 'nullable|boolean',
        ], $messages, $attributes);

        $data = $request->only([
            'sku','barcode','name','description','cost_price','selling_price','vat_rate','nature_id','minimum_stock','category_id'
        ]);
        $openingStock = (float) $request->input('stock', 0);
        $data['stock'] = 0;
        $data['minimum_stock'] = $data['minimum_stock'] ?? 0;
        $data['tracks_stock'] = $request->boolean('tracks_stock') || $openingStock > 0;
        if ((float) ($data['vat_rate'] ?? 0) !== 0.0) {
            $data['nature_id'] = null;
        }
        $data['is_active'] = $request->has('is_active') ? (bool) $request->input('is_active') : true;

        $product = DB::transaction(function () use ($data, $openingStock, $inventory, $request) {
            $product = Product::create($data);
            $inventory->recordOpeningStock($product, $openingStock, $request->user()?->id);

            return $product;
        });

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'product' => [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'barcode' => $product->barcode,
                    'description' => $product->description,
                    'selling_price' => $product->selling_price,
                    'vat_rate' => $product->vat_rate,
                    'nature_id' => $product->nature_id,
                    'serials' => [],
                ],
            ]);
        }

        return redirect()->route('products.index')->with('success', 'Prodotto creato con successo.');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $product = Product::with([
            'nature',
            'serials' => function ($query) {
                $query->orderBy('created_at', 'desc');
            },
            'receivedInvoiceLines' => function ($query) {
                $query->with(['receivedInvoice.supplier'])
                    ->orderByDesc(
                        ReceivedInvoice::query()
                            ->select('invoice_date')
                            ->whereColumn('received_invoices.id', 'received_invoice_lines.received_invoice_id')
                            ->limit(1)
                    )
                    ->orderByDesc('received_invoice_id')
                    ->orderByDesc('line_no');
            },
        ])->findOrFail($id);

        $purchaseHistory = $product->receivedInvoiceLines
            ->filter(fn ($line) => $line->receivedInvoice)
            ->values();

        $latestPurchaseLine = $purchaseHistory
            ->first(fn ($line) => $line->prezzo_unitario !== null)
            ?? $purchaseHistory->first();

        return view('products.show', compact('product', 'purchaseHistory', 'latestPurchaseLine'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $product = Product::with(['nature', 'serials' => function ($query) {
            $query->orderBy('created_at', 'desc');
        }])->findOrFail($id);
        $categories = $this->categoryTreeOptions();
        $natures = Nature::orderBy('nome')->get(['id', 'nome']);
        return view('products.edit', compact('product', 'categories', 'natures'));
    }

    private function categoryTreeOptions(): array
    {
        $all = ProductCategory::select('id', 'name', 'parent_id')
            ->orderBy('name')
            ->get();

        $byParent = $all->groupBy('parent_id');
        $options = [];

        $appendChildren = function ($parentId, string $prefix = '') use (&$appendChildren, $byParent, &$options): void {
            foreach ($byParent->get($parentId, collect()) as $category) {
                $options[$category->id] = $prefix . $category->name;
                $appendChildren($category->id, $prefix . '>> ');
            }
        };

        $appendChildren(null);
        $appendChildren(0);

        return $options;
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $product = Product::findOrFail($id);

        $messages = [
            'sku.regex' => 'Il codice interno può contenere solo lettere, numeri e trattini e non può superare ' . Product::SKU_MAX_LENGTH . ' caratteri.',
            'sku.max' => 'Il codice interno non può superare ' . Product::SKU_MAX_LENGTH . ' caratteri.',
        ];

        $attributes = [
            'sku' => 'codice interno',
            'stock' => 'disponibilità',
        ];

        $request->validate([
            'sku' => ['required', 'string', 'max:' . Product::SKU_MAX_LENGTH, 'regex:' . Product::SKU_PATTERN, "unique:products,sku,{$product->id}"],
            'barcode' => "nullable|string|max:255|unique:products,barcode,{$product->id}",
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'cost_price' => 'nullable|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'vat_rate' => 'nullable|numeric|min:0|max:100',
            'nature_id' => [
                'nullable',
                'exists:nature,id',
                Rule::requiredIf(fn () => (float) $request->input('vat_rate', 0) === 0.0),
            ],
            'minimum_stock' => 'nullable|numeric|min:0|regex:/^\d+(\.\d{1,3})?$/',
            'tracks_stock' => 'nullable|boolean',
            'category_id' => 'nullable|exists:product_categories,id',
            'is_active' => 'nullable|boolean',
        ], $messages, $attributes);

        $data = $request->only([
            'sku','barcode','name','description','cost_price','selling_price','vat_rate','nature_id','minimum_stock','category_id'
        ]);
        $data['minimum_stock'] = $data['minimum_stock'] ?? 0;
        $data['tracks_stock'] = $request->boolean('tracks_stock');
        if ((float) ($data['vat_rate'] ?? 0) !== 0.0) {
            $data['nature_id'] = null;
        }
        $data['is_active'] = $request->has('is_active') ? (bool) $request->input('is_active') : $product->is_active;

        $product->update($data);

        return redirect()->route('products.index')->with('success', 'Prodotto aggiornato con successo.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $product = Product::findOrFail($id);
        $product->delete();

        return redirect()->route('products.index')->with('success', 'Prodotto eliminato con successo.');
    }

    /**
     * Restore the specified resource from soft delete.
     */
    public function restore(string $id)
    {
        $product = Product::withTrashed()->findOrFail($id);
        $product->restore();

        return redirect()->route('products.index')->with('success', 'Prodotto ripristinato con successo.');
    }
}
