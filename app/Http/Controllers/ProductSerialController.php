<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductSerial;
use Illuminate\Http\Request;

class ProductSerialController extends Controller
{
    private const STATUSES = [
        'available',
        'sold',
        'reserved',
        'returned',
        'defective',
    ];

    public function store(Request $request, Product $product)
    {
        $validated = $request->validate([
            'serial_number' => 'required|string|max:255|unique:product_serials,serial_number',
            'status' => 'nullable|string|in:' . implode(',', self::STATUSES),
            'sold_at' => 'nullable|date',
            'invoice_id' => 'nullable|exists:invoices,id',
            'notes' => 'nullable|string',
        ]);

        $status = $validated['status'] ?? 'available';

        if ($status === 'sold' && empty($validated['sold_at'])) {
            $validated['sold_at'] = now();
        }

        $product->serials()->create([
            'serial_number' => $validated['serial_number'],
            'status' => $status,
            'sold_at' => $validated['sold_at'] ?? null,
            'invoice_id' => $validated['invoice_id'] ?? null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()
            ->route('products.show', $product)
            ->with('success', 'Serial number aggiunto con successo.');
    }

    public function update(Request $request, Product $product, ProductSerial $serial)
    {
        abort_unless($serial->product_id === $product->id, 404);

        $validated = $request->validate([
            'serial_number' => 'required|string|max:255|unique:product_serials,serial_number,' . $serial->id,
            'status' => 'required|string|in:' . implode(',', self::STATUSES),
            'sold_at' => 'nullable|date',
            'invoice_id' => 'nullable|exists:invoices,id',
            'notes' => 'nullable|string',
        ]);

        if (($validated['status'] ?? null) === 'sold' && empty($validated['sold_at'])) {
            $validated['sold_at'] = $serial->sold_at ?? now();
        }

        $serial->update($validated);

        return redirect()
            ->route('products.show', $product)
            ->with('success', 'Serial number aggiornato con successo.');
    }

    public function destroy(Product $product, ProductSerial $serial)
    {
        abort_unless($serial->product_id === $product->id, 404);

        $serial->delete();

        return redirect()
            ->route('products.show', $product)
            ->with('success', 'Serial number eliminato con successo.');
    }
}
