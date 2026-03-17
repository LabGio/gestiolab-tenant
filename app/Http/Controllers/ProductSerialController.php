<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductSerial;
use Illuminate\Http\Request;

class ProductSerialController extends Controller
{
    private const STATUSES = [
        'available',
        'shipped',
        'sold',
        'reserved',
        'returned',
        'defective',
    ];

    public function store(Request $request, Product $product)
    {
        $validated = $request->validate([
            'serial_number' => 'nullable|string|max:255|required_without:serial_numbers',
            'serial_numbers' => 'nullable|string|required_without:serial_number',
            'status' => 'nullable|string|in:' . implode(',', self::STATUSES),
            'sold_at' => 'nullable|date',
            'invoice_id' => 'nullable|exists:invoices,id',
            'notes' => 'nullable|string',
        ]);

        $status = $validated['status'] ?? 'available';

        if ($status === 'sold' && empty($validated['sold_at'])) {
            $validated['sold_at'] = now();
        }

        $serialNumbers = collect();

        if (!empty($validated['serial_number'])) {
            $serialNumbers->push(trim((string) $validated['serial_number']));
        }

        if (!empty($validated['serial_numbers'])) {
            $lines = preg_split('/\r\n|\r|\n/', (string) $validated['serial_numbers']) ?: [];
            $fromTextarea = collect($lines)
                ->map(fn ($serial) => trim((string) $serial))
                ->filter(fn ($serial) => $serial !== '');

            $serialNumbers = $serialNumbers->merge($fromTextarea);
        }

        $serialNumbers = $serialNumbers
            ->map(fn ($serial) => trim((string) $serial))
            ->filter(fn ($serial) => $serial !== '')
            ->unique()
            ->values();

        if ($serialNumbers->isEmpty()) {
            return redirect()->back()->with('error', 'Inserisci almeno un serial number valido.');
        }

        $created = 0;
        $skipped = [];

        foreach ($serialNumbers as $serialNumber) {
            if (ProductSerial::where('serial_number', $serialNumber)->exists()) {
                $skipped[] = $serialNumber;
                continue;
            }

            $product->serials()->create([
                'serial_number' => $serialNumber,
                'status' => $status,
                'sold_at' => $validated['sold_at'] ?? null,
                'invoice_id' => $validated['invoice_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ]);

            $created++;
        }

        if ($created === 0) {
            return redirect()->back()->with('error', 'Nessun serial number creato: risultano già tutti esistenti.');
        }

        $message = $created === 1
            ? 'Serial number aggiunto con successo.'
            : "Creati {$created} serial number con successo.";

        if (!empty($skipped)) {
            $message .= ' Saltati (già esistenti): ' . implode(', ', array_slice($skipped, 0, 10));
            if (count($skipped) > 10) {
                $message .= '…';
            }
        }

        return redirect()
            ->back()
            ->with('success', $message);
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
            ->back()
            ->with('success', 'Serial number aggiornato con successo.');
    }

    public function destroy(Product $product, ProductSerial $serial)
    {
        abort_unless($serial->product_id === $product->id, 404);

        $serial->delete();

        return redirect()
            ->back()
            ->with('success', 'Serial number eliminato con successo.');
    }
}
