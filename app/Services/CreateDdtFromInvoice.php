<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Ddt;
use App\Models\Invoice;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateDdtFromInvoice
{
    public function __construct(
        private ProductSerialDdtLinker $productSerialDdtLinker,
        private InventoryStockService $inventoryStockService
    ) {}

    /**
     * @param  array<int,float|int|string>|array<string,mixed>  $quantitiesByInvoiceItemId  [invoice_item_id => quantity]
     * @param  array<string,mixed>  $attributes
     */
    public function execute(Invoice $invoice, array $quantitiesByInvoiceItemId = [], array $attributes = []): Ddt
    {
        return DB::transaction(function () use ($invoice, $quantitiesByInvoiceItemId, $attributes) {
            $invoice->loadMissing('items.product', 'items.serials', 'items.ddtItems.serials', 'customer');

            if ($invoice->items->isEmpty()) {
                throw ValidationException::withMessages([
                    'invoice' => 'Impossibile creare un DDT: la fattura non ha righe.',
                ]);
            }

            $ddtDate = Arr::get($attributes, 'ddt_date', now());
            $status = Arr::get($attributes, 'status', 'draft');
            $notes = Arr::get($attributes, 'notes');

            $shippingAddressId = Arr::get($attributes, 'shipping_address_id');
            $shippingAddressId = ($shippingAddressId === null || $shippingAddressId === '') ? null : (int) $shippingAddressId;

            // Normalize input: remove zero/empty quantities
            $requested = [];
            foreach ($quantitiesByInvoiceItemId as $invoiceItemId => $qty) {
                if ($qty === null || $qty === '') {
                    continue;
                }
                $qtyFloat = round((float) $qty, 3);
                if ($qtyFloat <= 0) {
                    continue;
                }
                $requested[(int) $invoiceItemId] = $qtyFloat;
            }

            $invoiceItemIds = $invoice->items->pluck('id')->filter()->values();
            $shippedByInvoiceItemId = [];
            if ($invoiceItemIds->isNotEmpty()) {
                $shippedByInvoiceItemId = DB::table('ddt_items')
                    ->select('invoice_item_id', DB::raw('SUM(quantity) as shipped'))
                    ->where('tenant_id', app(TenantContext::class)->current()->getKey())
                    ->whereIn('invoice_item_id', $invoiceItemIds->all())
                    ->whereNotNull('invoice_item_id')
                    ->groupBy('invoice_item_id')
                    ->pluck('shipped', 'invoice_item_id')
                    ->toArray();
            }

            // Default: ship all remaining quantities
            if (empty($requested)) {
                foreach ($invoice->items as $item) {
                    $shipped = round((float) ($shippedByInvoiceItemId[$item->id] ?? 0), 3);
                    $remaining = max(0, round((float) $item->quantity - $shipped, 3));
                    if ($remaining > 0) {
                        $requested[$item->id] = $remaining;
                    }
                }
            }

            if (empty($requested)) {
                throw ValidationException::withMessages([
                    'items' => 'Impossibile creare un DDT: non ci sono quantità residue da spedire.',
                ]);
            }

            // If not provided, fallback to invoice shipping address or customer default
            if (! $shippingAddressId) {
                $shippingAddressId = $invoice->shipping_address_id ? (int) $invoice->shipping_address_id : null;
            }
            if (! $shippingAddressId) {
                $default = Address::query()
                    ->where('customer_id', $invoice->customer_id)
                    ->ofType('SHIPPING')
                    ->orderByDesc('is_default')
                    ->orderBy('address_id')
                    ->value('address_id');
                $shippingAddressId = $default ? (int) $default : null;
            }

            $ddt = Ddt::create([
                'customer_id' => $invoice->customer_id,
                'shipping_address_id' => $shippingAddressId,
                'order_id' => $invoice->order_id,
                'invoice_id' => $invoice->id,
                'ddt_date' => $ddtDate,
                'status' => $status,
                'total' => 0,
                'notes' => $notes,
            ]);

            $total = 0;
            $serialIdsByDdtItemId = [];
            foreach ($requested as $invoiceItemId => $qty) {
                $invoiceItem = $invoice->items->firstWhere('id', $invoiceItemId);
                if (! $invoiceItem) {
                    throw ValidationException::withMessages([
                        'items' => 'Riga fattura non valida (id: '.$invoiceItemId.').',
                    ]);
                }

                $alreadyShipped = round((float) ($shippedByInvoiceItemId[$invoiceItemId] ?? 0), 3);
                $remaining = max(0, round((float) $invoiceItem->quantity - $alreadyShipped, 3));

                if ($qty > $remaining) {
                    throw ValidationException::withMessages([
                        'items' => 'Quantità richiesta superiore al residuo per '.($invoiceItem->product->name ?? 'prodotto').'.',
                    ]);
                }

                $subtotal = $qty * (float) $invoiceItem->price;

                $selectedSerialIds = [];
                if ($invoiceItem->serials->isNotEmpty()) {
                    if (abs($qty - round($qty)) > 0.0001) {
                        throw ValidationException::withMessages([
                            'items' => 'Le righe con serial number devono avere quantità intera.',
                        ]);
                    }

                    $alreadyShippedSerialIds = $invoiceItem->ddtItems
                        ->flatMap(fn ($ddtItem) => $ddtItem->serials)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->unique()
                        ->values();

                    $selectedSerialIds = $invoiceItem->serials
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->reject(fn ($id) => $alreadyShippedSerialIds->contains($id))
                        ->take((int) round($qty))
                        ->values()
                        ->all();

                    if (count($selectedSerialIds) !== (int) round($qty)) {
                        throw ValidationException::withMessages([
                            'items' => 'Serial number insufficienti per creare il DDT dalla fattura.',
                        ]);
                    }
                }

                $ddtItem = $ddt->items()->create([
                    'invoice_item_id' => $invoiceItem->id,
                    'product_id' => $invoiceItem->product_id,
                    'nameproduct' => $invoiceItem->nameproduct ?? null,
                    'description' => $invoiceItem->description ?? ($invoiceItem->product->description ?? null),
                    'sku' => $invoiceItem->sku ?? ($invoiceItem->product->sku ?? null),
                    'barcode' => $invoiceItem->barcode ?? ($invoiceItem->product->barcode ?? null),
                    'quantity' => $qty,
                    'price' => $invoiceItem->price,
                    'vat_rate' => $invoiceItem->vat_rate ?? ($invoiceItem->product->vat_rate ?? 22.00),
                    'nature_id' => (float) ($invoiceItem->vat_rate ?? ($invoiceItem->product->vat_rate ?? 22.00)) === 0.0
                        ? ($invoiceItem->nature_id ?? ($invoiceItem->product->nature_id ?? null))
                        : null,
                    'subtotal' => $subtotal,
                ]);

                $serialIdsByDdtItemId[$ddtItem->id] = $selectedSerialIds;

                $total += $subtotal;
            }

            $ddt->update(['total' => $total]);

            $this->productSerialDdtLinker->syncForDdt($ddt, $serialIdsByDdtItemId);
            $this->inventoryStockService->syncDeliveredDdt($ddt, auth()->id());

            return $ddt;
        });
    }
}
