<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Product;
use App\Models\Ticket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TicketInvoicingService
{
    public function createDraftInvoiceFromTicket(Ticket $ticket): Invoice
    {
        $ticket->loadMissing(['customer', 'subscription.subscription']);

        if (!$ticket->customer) {
            throw new \InvalidArgumentException('Ticket senza cliente associato.');
        }

        if (!$ticket->subscription || !$ticket->subscription->subscription) {
            throw new \InvalidArgumentException('Ticket senza abbonamento associato.');
        }

        if ($ticket->invoice_id) {
            throw new \RuntimeException('Ticket già collegato a una fattura.');
        }

        $plan = $ticket->subscription->subscription;

        $connection = DB::connection();
        $connectionName = $connection->getName();

        return $connection->transaction(function () use ($ticket, $plan, $connectionName) {
            $invoice = new Invoice();
            $invoice->setConnection($connectionName);
            $invoice->fill([
                'customer_id' => $ticket->customer_id,
                'invoice_date' => now()->toDateString(),
                'status' => 'draft',
                'total' => 0,
                'notes' => trim("Da ticket #{$ticket->id}: {$ticket->title}"),
            ]);
            $invoice->save();

            $vatRate = 22.00;

            // 1) Riga abbonamento (quota)
            $subscriptionPrice = (float) $plan->price;
            if ($subscriptionPrice < 0) {
                $subscriptionPrice = 0;
            }

            $subscriptionProductName = 'Abbonamento assistenza: ' . $plan->name;
            $subscriptionProduct = $this->ensureServiceProduct(
                name: $subscriptionProductName,
                sellingPrice: $subscriptionPrice,
                vatRate: $vatRate,
                connectionName: $connectionName
            );

            $item = new InvoiceItem();
            $item->setConnection($connectionName);
            $item->fill([
                'invoice_id' => $invoice->id,
                'product_id' => $subscriptionProduct->id,
                'quantity' => 1,
                'price' => round($subscriptionPrice, 2),
                'vat_rate' => (float) ($subscriptionProduct->vat_rate ?? $vatRate),
                'subtotal' => round($subscriptionPrice, 2),
            ]);
            $item->save();

            // 2) Riga ore extra (se presenti)
            $extraMinutes = (int) ($ticket->extra_minutes ?? 0);
            if ($extraMinutes > 0) {
                $monthlyHours = (int) ($ticket->subscription->monthly_hours ?? 0);
                if ($monthlyHours <= 0) {
                    throw new \RuntimeException('Impossibile calcolare tariffa ore extra: monthly_hours non valido.');
                }

                $hourlyRate = round(((float) $plan->price) / $monthlyHours, 2);
                if ($hourlyRate <= 0) {
                    throw new \RuntimeException('Impossibile calcolare tariffa ore extra: tariffa oraria non valida.');
                }

                $extraHours = $extraMinutes / 60;
                $extraAmount = round($extraHours * $hourlyRate, 2);

                if ($extraAmount > 0) {
                    $extraProductName = 'Assistenza - Ore extra';
                    $extraProduct = $this->ensureServiceProduct(
                        name: $extraProductName,
                        sellingPrice: $hourlyRate,
                        vatRate: $vatRate,
                        connectionName: $connectionName
                    );

                    $extraItem = new InvoiceItem();
                    $extraItem->setConnection($connectionName);
                    $extraItem->fill([
                        'invoice_id' => $invoice->id,
                        'product_id' => $extraProduct->id,
                        'quantity' => 1,
                        'price' => $extraAmount,
                        'vat_rate' => (float) ($extraProduct->vat_rate ?? $vatRate),
                        'subtotal' => $extraAmount,
                    ]);
                    $extraItem->save();

                    $invoice->notes = trim(($invoice->notes ? ($invoice->notes . "\n") : '') . "Ore extra: {$extraMinutes} min (tariffa ~€{$hourlyRate}/h)");
                    $invoice->saveQuietly();
                }
            }

            $total = (float) InvoiceItem::on($connectionName)->where('invoice_id', $invoice->id)->sum('subtotal');
            $invoice->total = round($total, 2);
            $invoice->save();

            $ticket->invoice_id = $invoice->id;
            $ticket->save();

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

        // Products table requires sku/barcode/cost_price. We generate deterministic-unique-ish values.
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
