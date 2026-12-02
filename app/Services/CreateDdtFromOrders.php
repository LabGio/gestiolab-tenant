<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Ddt;
use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateDdtFromOrders
{
    public function __construct(private readonly InventoryStockService $inventoryStockService) {}

    /**
     * Crea un unico DDT partendo da N ordini (stesso cliente), spedendo le quantità residue.
     *
     * @param  Collection<int,Order>|array<int,Order>  $orders
     */
    public function execute(Collection|array $orders): Ddt
    {
        $collection = $orders instanceof Collection ? $orders : collect($orders);

        return DB::transaction(function () use ($collection) {
            if ($collection->isEmpty()) {
                throw ValidationException::withMessages([
                    'orders' => 'Seleziona almeno un ordine.',
                ]);
            }

            $collection->each(function (Order $order) {
                $order->loadMissing('items.product');
            });

            $customerIds = $collection->pluck('customer_id')->unique()->values();
            if ($customerIds->count() !== 1) {
                throw ValidationException::withMessages([
                    'orders' => 'Gli ordini selezionati devono appartenere allo stesso cliente.',
                ]);
            }

            $orderItemIds = $collection
                ->flatMap(fn (Order $o) => $o->items->pluck('id'))
                ->filter()
                ->values();

            if ($orderItemIds->isEmpty()) {
                throw ValidationException::withMessages([
                    'orders' => 'Gli ordini selezionati non hanno righe.',
                ]);
            }

            // Precompute shipped quantities by order_item_id
            $shippedByOrderItemId = DB::table('ddt_items')
                ->select('order_item_id', DB::raw('SUM(quantity) as shipped'))
                ->where('tenant_id', app(TenantContext::class)->current()->getKey())
                ->whereIn('order_item_id', $orderItemIds->all())
                ->whereNotNull('order_item_id')
                ->groupBy('order_item_id')
                ->pluck('shipped', 'order_item_id')
                ->toArray();

            $customerId = (int) $customerIds->first();
            $defaultShippingAddressId = Address::query()
                ->where('customer_id', $customerId)
                ->ofType('SHIPPING')
                ->orderByDesc('is_default')
                ->orderBy('address_id')
                ->value('address_id');

            $ddt = Ddt::create([
                'customer_id' => $customerId,
                'shipping_address_id' => $defaultShippingAddressId,
                // Multi-order DDT: keep order_id null
                'order_id' => null,
                'ddt_date' => now(),
                'status' => 'draft',
                'total' => 0,
            ]);

            $total = 0;
            $createdAny = false;

            foreach ($collection as $order) {
                foreach ($order->items as $orderItem) {
                    $shipped = round((float) ($shippedByOrderItemId[$orderItem->id] ?? 0), 3);
                    $remaining = max(0, round((float) $orderItem->quantity - $shipped, 3));

                    if ($remaining <= 0) {
                        continue;
                    }

                    $createdAny = true;
                    $subtotal = $remaining * (float) $orderItem->price;

                    $ddt->items()->create([
                        'order_item_id' => $orderItem->id,
                        'product_id' => $orderItem->product_id,
                        'nameproduct' => $orderItem->nameproduct ?? ($orderItem->product->name ?? null),
                        'description' => $orderItem->description ?? ($orderItem->product->description ?? null),
                        'sku' => $orderItem->sku ?? ($orderItem->product->sku ?? null),
                        'barcode' => $orderItem->barcode ?? ($orderItem->product->barcode ?? null),
                        'quantity' => $remaining,
                        'price' => $orderItem->price,
                        'vat_rate' => $orderItem->vat_rate ?? ($orderItem->product->vat_rate ?? 22.00),
                        'nature_id' => (float) ($orderItem->vat_rate ?? ($orderItem->product->vat_rate ?? 22.00)) === 0.0
                            ? ($orderItem->product->nature_id ?? null)
                            : null,
                        'subtotal' => $subtotal,
                    ]);

                    $total += $subtotal;
                }
            }

            if (! $createdAny) {
                throw ValidationException::withMessages([
                    'orders' => 'Impossibile creare un DDT: non ci sono quantità residue da spedire negli ordini selezionati.',
                ]);
            }

            $ddt->update(['total' => $total]);
            $this->inventoryStockService->syncDeliveredDdt($ddt, auth()->id());

            return $ddt;
        });
    }
}
