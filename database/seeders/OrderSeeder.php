<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\Quote;
use Faker\Factory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class OrderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $quotes = Quote::query()->with(['items', 'items.product'])->orderBy('id')->limit(10)->get();
        if ($quotes->isEmpty()) {
            return;
        }

        $faker = Factory::create('it_IT');
        $faker->seed(20260130);

        Carbon::setTestNow(Carbon::create(2026, 1, 2, 0, 0, 0));

        foreach ($quotes as $quote) {
            $orderDate = $quote->quote_date
                ? $quote->quote_date->copy()->addDays(1)
                : now()->addDays(1);

            $order = Order::create([
                'customer_id' => (int) $quote->customer_id,
                'quote_id' => (int) $quote->id,
                'order_date' => $orderDate->toDateString(),
                'total' => 0,
                'status' => $faker->randomElement(['pending', 'confirmed']),
                'notes' => $faker->boolean(25) ? $faker->sentence() : null,
            ]);

            $total = 0.0;
            foreach ($quote->items as $quoteItem) {
                $subtotal = round((int) $quoteItem->quantity * (float) $quoteItem->price, 2);

                $order->items()->create([
                    'product_id' => (int) $quoteItem->product_id,
                    'quantity' => (int) $quoteItem->quantity,
                    'price' => (float) $quoteItem->price,
                    'vat_rate' => $quoteItem->vat_rate ?? ($quoteItem->product->vat_rate ?? 22.00),
                    'subtotal' => $subtotal,
                ]);

                $total += $subtotal;
            }

            $order->update(['total' => round($total, 2)]);
        }

        Carbon::setTestNow();
    }
}
