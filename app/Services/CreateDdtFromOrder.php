<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Ddt;
use App\Models\Order;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateDdtFromOrder
{
    public function __construct(private readonly InventoryStockService $inventoryStockService) {}

    /**
     * @param  array<int,float|int|string>|array<string,mixed>  $quantitiesByOrderItemId  [order_item_id => quantity]
     * @param  array<string,mixed>  $attributes
     */
    public function execute(Order $order, array $quantitiesByOrderItemId = [], array $attributes = []): Ddt
    {
        return DB::transaction(function () use ($order, $quantitiesByOrderItemId, $attributes) {
            $order->loadMissing('items.product');

            if ($order->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'Impossibile creare un DDT: l\'ordine non ha righe.',
                ]);
            }

            $ddtDate = Arr::get($attributes, 'ddt_date', now());
            $status = Arr::get($attributes, 'status', 'draft');
            $notes = Arr::get($attributes, 'notes');

            // Normalize input: remove zero/empty quantities
            $requested = [];
            foreach ($quantitiesByOrderItemId as $orderItemId => $qty) {
                if ($qty === null || $qty === '') {
                    continue;
                }
                $qtyFloat = round((float) $qty, 3);
                if ($qtyFloat <= 0) {
                    continue;
                }
                $requested[(int) $orderItemId] = $qtyFloat;
            }

            // Default: ship all remaining quantities
            if (empty($requested)) {
                foreach ($order->items as $item) {
                    if ($item->remaining_quantity > 0) {
                        $requested[$item->id] = $item->remaining_quantity;
                    }
                }
            }

            if (empty($requested)) {
                throw ValidationException::withMessages([
                    'items' => 'Impossibile creare un DDT: non ci sono quantità residue da spedire.',
                ]);
            }

            $defaultShippingAddressId = Address::query()
                ->where('customer_id', $order->customer_id)
                ->ofType('SHIPPING')
                ->orderByDesc('is_default')
                ->orderBy('address_id')
                ->value('address_id');

            $ddt = Ddt::create([
                'customer_id' => $order->customer_id,
                'shipping_address_id' => $defaultShippingAddressId,
                'order_id' => $order->id,
                'ddt_date' => $ddtDate,
                'status' => $status,
                'total' => 0,
                'notes' => $notes,
            ]);

            $total = 0;
            foreach ($requested as $orderItemId => $qty) {
                $orderItem = $order->items->firstWhere('id', $orderItemId);
                if (! $orderItem) {
                    throw ValidationException::withMessages([
                        'items' => 'Riga ordine non valida (id: '.$orderItemId.').',
                    ]);
                }

                if ($qty > $orderItem->remaining_quantity) {
                    throw ValidationException::withMessages([
                        'items' => 'Quantità richiesta superiore al residuo per '.($orderItem->product->name ?? 'prodotto').'.',
                    ]);
                }

                $subtotal = $qty * (float) $orderItem->price;

                $ddt->items()->create([
                    'order_item_id' => $orderItem->id,
                    'product_id' => $orderItem->product_id,
                    'nameproduct' => $orderItem->nameproduct ?? ($orderItem->product->name ?? null),
                    'quantity' => $qty,
                    'price' => $orderItem->price,
                    'vat_rate' => $orderItem->vat_rate ?? ($orderItem->product->vat_rate ?? 22.00),
                    'nature_id' => (float) ($orderItem->vat_rate ?? ($orderItem->product->vat_rate ?? 22.00)) === 0.0
                        ? ($orderItem->product->nature_id ?? null)
                        : null,
                    'subtotal' => $subtotal,
                ]);

                $total += $subtotal;
            }

            $ddt->update(['total' => $total]);
            $this->inventoryStockService->syncDeliveredDdt($ddt, auth()->id());

            return $ddt;
        });
    }
}
