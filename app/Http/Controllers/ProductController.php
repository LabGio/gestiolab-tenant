<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\Request;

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
        $categories = \App\Models\ProductCategory::orderBy('name')->pluck('name', 'id');
        return view('products.create', compact('categories'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            'sku' => 'required|string|max:255|unique:products,sku',
            'barcode' => 'nullable|string|max:255|unique:products,barcode',
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'cost_price' => 'nullable|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'vat_rate' => 'nullable|numeric|min:0|max:100',
            'stock' => 'required|integer|min:0',
            'category_id' => 'nullable|exists:product_categories,id',
            'is_active' => 'nullable|boolean',
        ]);

        $data = $request->only([
            'sku','barcode','name','description','cost_price','selling_price','vat_rate','stock','category_id'
        ]);
        $data['is_active'] = $request->has('is_active') ? (bool) $request->input('is_active') : true;

        $product = Product::create($data);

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
        $product = Product::with(['serials' => function ($query) {
            $query->orderBy('created_at', 'desc');
        }])->findOrFail($id);
        return view('products.show', compact('product'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $product = Product::findOrFail($id);
        $categories = \App\Models\ProductCategory::orderBy('name')->pluck('name', 'id');
        return view('products.edit', compact('product', 'categories'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $product = Product::findOrFail($id);

        $request->validate([
            'sku' => "required|string|max:255|unique:products,sku,{$product->id}",
            'barcode' => "nullable|string|max:255|unique:products,barcode,{$product->id}",
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'cost_price' => 'nullable|numeric|min:0',
            'selling_price' => 'required|numeric|min:0',
            'vat_rate' => 'nullable|numeric|min:0|max:100',
            'stock' => 'required|integer|min:0',
            'category_id' => 'nullable|exists:product_categories,id',
            'is_active' => 'nullable|boolean',
        ]);

        $data = $request->only([
            'sku','barcode','name','description','cost_price','selling_price','vat_rate','stock','category_id'
        ]);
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
