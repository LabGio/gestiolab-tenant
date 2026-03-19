<?php

namespace App\Services;

use App\Models\CustomerSubscription;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerSubscriptionInvoicingService
{
    public function createDraftInvoiceForSubscription(CustomerSubscription $customerSubscription): Invoice
    {
        $customerSubscription->loadMissing(['customer', 'subscription']);

        if (!$customerSubscription->customer) {
            throw new \InvalidArgumentException('Abbonamento cliente senza cliente associato.');
        }

        if (!$customerSubscription->subscription) {
            throw new \InvalidArgumentException('Abbonamento cliente senza piano associato.');
        }

        if ($customerSubscription->status !== 'active') {
            throw new \RuntimeException('Puoi fatturare solo abbonamenti in stato attivo.');
        }

        $connection = DB::connection();
        $connectionName = $connection->getName();

        $existing = Invoice::on($connectionName)
            ->where('customer_subscription_id', $customerSubscription->id)
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $plan = $customerSubscription->subscription;
        $vatRate = 22.00;
        $price = (float) $plan->price;
        if ($price < 0) {
            $price = 0;
        }

        return $connection->transaction(function () use ($customerSubscription, $plan, $price, $vatRate, $connectionName) {
            $invoice = new Invoice();
            $invoice->setConnection($connectionName);
            $invoice->fill([
                'customer_id' => $customerSubscription->customer_id,
                'payment_method_id' => $customerSubscription->customer?->payment_method_id,
                'customer_subscription_id' => $customerSubscription->id,
                'invoice_date' => ($customerSubscription->start_date?->toDateString()) ?: now()->toDateString(),
                'status' => 'draft',
                'total' => 0,
                'notes' => trim(sprintf(
                    'Quota abbonamento CS#%d (%s) - periodo %s → %s',
                    $customerSubscription->id,
                    $plan->name,
                    $customerSubscription->start_date?->toDateString() ?? '—',
                    $customerSubscription->end_date?->toDateString() ?? '—'
                )),
            ]);
            $invoice->save();

            $productName = 'Abbonamento assistenza: ' . $plan->name;
            $product = $this->ensureServiceProduct(
                name: $productName,
                sellingPrice: $price,
                vatRate: $vatRate,
                connectionName: $connectionName
            );

            $item = new InvoiceItem();
            $item->setConnection($connectionName);
            $item->fill([
                'invoice_id' => $invoice->id,
                'product_id' => $product->id,
                'quantity' => 1,
                'price' => round($price, 2),
                'vat_rate' => (float) ($product->vat_rate ?? $vatRate),
                'subtotal' => round($price, 2),
            ]);
            $item->save();

            $invoice->total = (float) InvoiceItem::on($connectionName)->where('invoice_id', $invoice->id)->sum('subtotal');
            $invoice->save();

            (new InvoiceScadenzaService())->syncForInvoice($invoice->fresh(['paymentMethod', 'payments', 'advanceRelations']));

            return $invoice;
        });
    }

    private function ensureServiceProduct(string $name, float $sellingPrice, float $vatRate, string $connectionName): Product
    {
        $product = Product::on($connectionName)->where('name', $name)->first();
        if ($product) {
            $dirty = false;

            if ($sellingPrice >= 0 && (float) $product->selling_price !== (float) $sellingPrice) {
                $product->selling_price = $sellingPrice;
                $dirty = true;
            }

            if (!is_null($vatRate) && (float) $product->vat_rate !== (float) $vatRate) {
                $product->vat_rate = $vatRate;
                $dirty = true;
            }

            if ($dirty) {
                $product->save();
            }

            return $product;
        }

        $sku = $this->generateUniqueSku('SVC', $connectionName);
        $barcode = $this->generateUniqueBarcode($connectionName);

        $newProduct = new Product();
        $newProduct->setConnection($connectionName);
        $newProduct->fill([
            'sku' => $sku,
            'barcode' => $barcode,
            'name' => $name,
            'description' => $name,
            'cost_price' => 0.00,
            'selling_price' => max(0, $sellingPrice),
            'vat_rate' => $vatRate,
            'stock' => 0,
            'category_id' => null,
            'is_active' => true,
        ]);
        $newProduct->save();

        return $newProduct;
    }

    private function generateUniqueSku(string $prefix, string $connectionName): string
    {
        do {
            $candidate = strtoupper($prefix) . '-' . strtoupper(Str::random(10));
        } while (Product::on($connectionName)->where('sku', $candidate)->exists());

        return $candidate;
    }

    private function generateUniqueBarcode(string $connectionName): string
    {
        do {
            $candidate = str_pad((string) random_int(0, 9999999999999), 13, '0', STR_PAD_LEFT);
        } while (Product::on($connectionName)->where('barcode', $candidate)->exists());

        return $candidate;
    }
}
