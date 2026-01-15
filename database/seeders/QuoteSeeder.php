<?php

namespace Database\Seeders;

use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Database\Seeder;

class QuoteSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $customers = Customer::query()->pluck('id');
        $products = Product::query()->get(['id', 'selling_price', 'vat_rate']);

        if ($customers->isEmpty() || $products->isEmpty()) {
            return;
        }

        for ($i = 0; $i < 50; $i++) {
            $quote = Quote::create([
                'customer_id' => (int) $customers->random(),
                'quote_date' => now()->subDays(fake()->numberBetween(0, 365))->toDateString(),
                'total' => 0,
                'status' => fake()->randomElement(['draft', 'sent', 'accepted', 'rejected']),
            ]);

            $itemsCount = fake()->numberBetween(5, 10);
            $selectedProducts = $products->random(min($itemsCount, $products->count()));

            $total = 0.0;
            foreach ($selectedProducts as $product) {
                $qty = fake()->numberBetween(1, 10);
                $price = (float) ($product->selling_price ?? 0);
                $subtotal = round($qty * $price, 2);

                $quote->items()->create([
                    'product_id' => $product->id,
                    'quantity' => $qty,
                    'price' => $price,
                    'vat_rate' => $product->vat_rate ?? 22.00,
                    'subtotal' => $subtotal,
                ]);

                $total += $subtotal;
            }

            $quote->update(['total' => round($total, 2)]);
        }
    }
}
