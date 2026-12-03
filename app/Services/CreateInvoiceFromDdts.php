<?php

namespace App\Services;

use App\Models\Ddt;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Address;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateInvoiceFromDdts
{
    /**
     * @param Collection<int,Ddt>|array<int,Ddt> $ddts
     */
    public function execute(Collection|array $ddts): Invoice
    {
        $collection = $ddts instanceof Collection ? $ddts : collect($ddts);

        return DB::transaction(function () use ($collection) {
            if ($collection->isEmpty()) {
                throw ValidationException::withMessages([
                    'ddts' => 'Seleziona almeno un DDT.'
                ]);
            }

            $collection->each(function (Ddt $ddt) {
                $ddt->assertWritable();
                $ddt->loadMissing('items.product', 'items.serials', 'order');
            });

            $customerIds = $collection->pluck('customer_id')->unique()->values();
            if ($customerIds->count() !== 1) {
                throw ValidationException::withMessages([
                    'ddts' => 'I DDT selezionati devono appartenere allo stesso cliente.'
                ]);
            }

            if ($collection->firstWhere('invoice_id', '!=', null)) {
                throw ValidationException::withMessages([
                    'ddts' => 'Uno o più DDT risultano già fatturati.'
                ]);
            }

            $orderIds = $collection->pluck('order_id')->filter()->unique()->values();
            $orderId = $orderIds->count() === 1 ? (int) $orderIds->first() : null;

            $customerId = (int) $customerIds->first();
            $customer = Customer::findOrFail($customerId);

            $shippingIds = $collection->pluck('shipping_address_id')->filter()->unique()->values();
            $shippingAddressId = null;
            if ($shippingIds->count() === 1) {
                $shippingAddressId = (int) $shippingIds->first();
            } elseif ($shippingIds->count() === 0) {
                $shippingAddressId = Address::query()
                    ->where('customer_id', $customerId)
                    ->ofType('SHIPPING')
                    ->orderByDesc('is_default')
                    ->orderBy('address_id')
                    ->value('address_id');
                $shippingAddressId = $shippingAddressId ? (int) $shippingAddressId : null;
            }

            if ($orderId) {
                $existing = Invoice::where('order_id', $orderId)->first();
                if ($existing) {
                    throw ValidationException::withMessages([
                        'order' => 'Esiste già una fattura per questo ordine.'
                    ]);
                }
            }

            $invoice = Invoice::create([
                'customer_id' => $customerId,
                'shipping_address_id' => $shippingAddressId,
                'payment_method_id' => $customer->payment_method_id,
                'order_id' => $orderId,
                'invoice_date' => now(),
                'status' => 'draft',
                'total' => 0,
            ]);

            $total = 0;
            foreach ($collection as $ddt) {
                foreach ($ddt->items as $item) {
                    $subtotal = (float) $item->subtotal;
                    $vatRate = $item->vat_rate ?? ($item->product->vat_rate ?? 22.00);
                    $invoiceItem = $invoice->items()->create([
                        'product_id' => $item->product_id,
                        'nameproduct' => $item->nameproduct ?? ($item->product->name ?? null),
                        'description' => $item->description ?? ($item->product->description ?? null),
                        'sku' => $item->sku ?? ($item->product->sku ?? null),
                        'barcode' => $item->barcode ?? ($item->product->barcode ?? null),
                        'quantity' => $item->quantity,
                        'price' => $item->price,
                        'vat_rate' => $vatRate,
                        'nature_id' => (float) $vatRate === 0.0 ? ($item->nature_id ?? ($item->product->nature_id ?? null)) : null,
                        'subtotal' => $subtotal,
                    ]);

                    $item->invoice_item_id = $invoiceItem->id;
                    $item->save();

                    $total += $subtotal;
                }

                $ddt->update(['invoice_id' => $invoice->id]);
            }

            $invoice->update(['total' => $total]);

            (new InvoiceScadenzaService())->syncForInvoice($invoice->fresh(['paymentMethod', 'payments', 'advanceRelations']));

            return $invoice;
        });
    }
}
