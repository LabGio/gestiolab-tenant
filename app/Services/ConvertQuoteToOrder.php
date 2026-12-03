<?php

namespace App\Services;

use App\Models\Quote;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ConvertQuoteToOrder
{
    public function execute(Quote $quote): Order
    {
        return DB::transaction(function () use ($quote) {

            // Validazioni di dominio
            if ($quote->status !== 'accepted') {
                throw ValidationException::withMessages([
                    'status' => 'La quotazione deve essere accettata per generare un ordine.'
                ]);
            }

            if ($quote->order) {
                throw ValidationException::withMessages([
                    'order' => 'La quotazione è già stata convertita in ordine.'
                ]);
            }

            // Creazione ordine
            $order = Order::create([
                'quote_id'   => $quote->id,
                'customer_id'=> $quote->customer_id,
                'order_date' => now(),
                'status'     => 'pending',
                'total'      => 0,
            ]);

            // Copia righe
            foreach ($quote->items as $item) {
                $order->items()->create([
                    'product_id' => $item->product_id,
                    'description' => $item->description ?? ($item->product->description ?? null),
                    'sku' => $item->sku ?? ($item->product->sku ?? null),
                    'barcode' => $item->barcode ?? ($item->product->barcode ?? null),
                    'quantity'   => $item->quantity,
                    'price'      => $item->price,
                    'subtotal'   => $item->subtotal,
                    'vat_rate'   => $item->vat_rate ?? ($item->product->vat_rate ?? 22.00),
                ]);
            }

            // Calcolo totale
            $total = $order->items->sum(
                fn ($item) => $item->quantity * $item->price
            );

            $order->update(['total' => $total]);

            // Aggiornamento stato quote
            $quote->update([
                'status' => 'converted',
            ]);

            return $order;
        });
    }
}
