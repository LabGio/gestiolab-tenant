<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Services\InventoryStockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockMovementController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request): View
    {
        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'stock', 'minimum_stock']);

        $lowStockProducts = Product::query()
            ->where('is_active', true)
            ->where('tracks_stock', true)
            ->where('minimum_stock', '>', 0)
            ->whereColumn('stock', '<=', 'minimum_stock')
            ->orderBy('stock')
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'stock', 'minimum_stock']);

        $movements = StockMovement::query()
            ->with([
                'product:id,sku,name',
                'ddt:id,ddt_number',
                'receivedInvoice:id,invoice_number',
                'creator:id,name',
            ])
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', (int) $request->input('product_id')))
            ->latest('id')
            ->paginate(30);

        $selectedProductId = $request->input('product_id');

        return view('stock-movements.index', compact('products', 'lowStockProducts', 'movements', 'selectedProductId'));
    }

    public function store(Request $request, InventoryStockService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'operation' => ['required', 'in:in,out,count'],
            'quantity' => ['required', 'numeric', 'min:0', 'regex:/^\d+(\.\d{1,3})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validated['operation'] !== 'count' && (float) $validated['quantity'] <= 0) {
            return back()
                ->withErrors(['quantity' => 'Inserisci una quantità maggiore di zero.'])
                ->withInput();
        }

        $product = Product::query()->findOrFail($validated['product_id']);
        $movement = $inventory->applyManualMovement(
            $product,
            $validated['operation'],
            (float) $validated['quantity'],
            $validated['notes'] ?? null,
            $request->user()?->id
        );

        $message = $movement
            ? 'Movimento di magazzino registrato.'
            : 'La giacenza conteggiata coincide con quella registrata: nessun movimento necessario.';

        return redirect()->route('stock-movements.index')->with('success', $message);
    }
}
