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

        if ($ticket->invoice_id) {
            throw new \RuntimeException('Ticket già collegato a una fattura.');
        }

        $customerSubscription = $ticket->subscription;
        $plan = $customerSubscription?->subscription;

        $connection = DB::connection();
        $connectionName = $connection->getName();

        return $connection->transaction(function () use ($ticket, $customerSubscription, $plan, $connectionName) {
            $invoice = new Invoice();
            $invoice->setConnection($connectionName);
            $invoice->fill([
                'customer_id' => $ticket->customer_id,
                'payment_method_id' => $ticket->customer?->payment_method_id,
                'customer_subscription_id' => $customerSubscription?->id,
                'invoice_date' => now()->toDateString(),
                'status' => 'draft',
                'total' => 0,
                'notes' => trim("Da ticket #{$ticket->id}: {$ticket->title}"),
            ]);
            $invoice->save();

            $vatRate = 22.00;

            if ($customerSubscription && $plan) {
                if ($plan->isFlatRate()) {
                    throw new \RuntimeException('Il ticket è coperto da un abbonamento forfettario: non ci sono extra da fatturare.');
                }

                // Ticket con abbonamento: nessun diritto di chiamata; fatturiamo solo le ore extra (se policy=invoice_immediate)
                $extraMinutes = (int) ($ticket->extra_minutes ?? 0);
                if ($extraMinutes <= 0) {
                    throw new \RuntimeException('Nessuna ora extra da fatturare per questo ticket.');
                }

                $hourlyRate = $this->resolveHourlyRateForSubscription($plan, $customerSubscription);
                if ($hourlyRate <= 0) {
                    throw new \RuntimeException('Impossibile determinare la tariffa oraria per le ore extra.');
                }

                $qtyHours = round($extraMinutes / 60, 2);
                $subtotal = round($qtyHours * $hourlyRate, 2);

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
                    'quantity' => $qtyHours,
                    'price' => round($hourlyRate, 2),
                    'vat_rate' => (float) ($extraProduct->vat_rate ?? $vatRate),
                    'subtotal' => $subtotal,
                ]);
                $extraItem->save();

                $invoice->notes = trim(($invoice->notes ? ($invoice->notes . "\n") : '') . "Ore extra: {$extraMinutes} min (tariffa €" . number_format($hourlyRate, 2, '.', '') . "/h)");
                $invoice->saveQuietly();
            } else {
                // Ticket senza abbonamento: diritto di chiamata + ore oltre soglia inclusa
                $totalMinutes = (int) ($ticket->worked_minutes ?? 0);
                if ($totalMinutes <= 0) {
                    throw new \RuntimeException('Nessun minuto registrato: impossibile creare fattura.');
                }

                $calloutFee = (float) config('assistance.callout_fee', 40.00);
                $includedMinutes = (int) config('assistance.callout_included_minutes', 30);
                $hourlyRate = (float) config('assistance.hourly_rate', 40.00);

                $calloutProductName = 'Diritto di chiamata (include ' . $includedMinutes . ' min)';
                $calloutProduct = $this->ensureServiceProduct(
                    name: $calloutProductName,
                    sellingPrice: $calloutFee,
                    vatRate: $vatRate,
                    connectionName: $connectionName
                );

                $calloutItem = new InvoiceItem();
                $calloutItem->setConnection($connectionName);
                $calloutItem->fill([
                    'invoice_id' => $invoice->id,
                    'product_id' => $calloutProduct->id,
                    'quantity' => 1,
                    'price' => round($calloutFee, 2),
                    'vat_rate' => (float) ($calloutProduct->vat_rate ?? $vatRate),
                    'subtotal' => round($calloutFee, 2),
                ]);
                $calloutItem->save();

                $billableMinutes = max($totalMinutes - $includedMinutes, 0);
                if ($billableMinutes > 0) {
                    if ($hourlyRate <= 0) {
                        throw new \RuntimeException('Tariffa oraria non valida per ticket senza abbonamento.');
                    }

                    $qtyHours = round($billableMinutes / 60, 2);
                    $subtotal = round($qtyHours * $hourlyRate, 2);

                    $serviceProductName = 'Assistenza - Ore';
                    $serviceProduct = $this->ensureServiceProduct(
                        name: $serviceProductName,
                        sellingPrice: $hourlyRate,
                        vatRate: $vatRate,
                        connectionName: $connectionName
                    );

                    $serviceItem = new InvoiceItem();
                    $serviceItem->setConnection($connectionName);
                    $serviceItem->fill([
                        'invoice_id' => $invoice->id,
                        'product_id' => $serviceProduct->id,
                        'quantity' => $qtyHours,
                        'price' => round($hourlyRate, 2),
                        'vat_rate' => (float) ($serviceProduct->vat_rate ?? $vatRate),
                        'subtotal' => $subtotal,
                    ]);
                    $serviceItem->save();

                    $invoice->notes = trim(($invoice->notes ? ($invoice->notes . "\n") : '') . "Minuti totali: {$totalMinutes}; inclusi: {$includedMinutes}; fatturati: {$billableMinutes} (tariffa €" . number_format($hourlyRate, 2, '.', '') . "/h)");
                    $invoice->saveQuietly();
                }
            }

            $total = (float) InvoiceItem::on($connectionName)->where('invoice_id', $invoice->id)->sum('subtotal');
            $invoice->total = round($total, 2);
            $invoice->save();

            (new InvoiceScadenzaService())->syncForInvoice($invoice->fresh(['paymentMethod', 'payments', 'advanceRelations']));

            $ticket->invoice_id = $invoice->id;
            $ticket->save();

            return $invoice;
        });
    }

    private function resolveHourlyRateForSubscription($plan, $customerSubscription): float
    {
        if (method_exists($plan, 'isFlatRate') && $plan->isFlatRate()) {
            return 0;
        }

        $rate = (float) ($plan->hourly_rate ?? 0);
        if ($rate > 0) {
            return round($rate, 2);
        }

        $hours = (int) ($customerSubscription->monthly_hours ?? $plan->monthly_hours ?? 0);
        $price = (float) ($plan->price ?? 0);
        if ($hours <= 0 || $price <= 0) {
            return 0;
        }

        return round($price / $hours, 2);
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
