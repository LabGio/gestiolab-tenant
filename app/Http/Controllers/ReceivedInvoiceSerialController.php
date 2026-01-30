<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\ReceivedInvoice;
use Illuminate\Http\Request;

class ReceivedInvoiceSerialController extends Controller
{
    public function store(Request $request, ReceivedInvoice $invoice)
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'serial_numbers' => ['required', 'string'],
            'notes' => ['nullable', 'string'],
        ]);

        $product = Product::findOrFail((int) $validated['product_id']);

        $raw = (string) $validated['serial_numbers'];
        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];

        $serialNumbers = collect($lines)
            ->map(fn ($s) => trim((string) $s))
            ->filter(fn ($s) => $s !== '')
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

            ProductSerial::create([
                'product_id' => $product->id,
                'serial_number' => $serialNumber,
                'status' => 'available',
                'received_invoice_id' => $invoice->id,
                'notes' => $validated['notes'] ?? null,
            ]);

            $created++;
        }

        $message = "Creati {$created} serial number per {$product->name}.";
        if (!empty($skipped)) {
            $message .= ' Saltati (già esistenti): ' . implode(', ', array_slice($skipped, 0, 10));
            if (count($skipped) > 10) {
                $message .= '…';
            }
        }

        return redirect()->back()->with('success', $message);
    }

    public function destroy(ReceivedInvoice $invoice, ProductSerial $serial)
    {
        abort_unless((int) $serial->received_invoice_id === (int) $invoice->id, 404);

        // Non eliminiamo necessariamente il serial: lo "stacchiamo" dalla fattura passiva.
        $serial->received_invoice_id = null;
        $serial->save();

        return redirect()->back()->with('success', 'Serial scollegato dalla fattura ricevuta.');
    }
}
