<?php

namespace Database\Seeders;

use App\Models\Quote;
use App\Models\Customer;
use App\Models\Product;
use Faker\Factory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class QuoteSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $customers = Customer::query()->orderBy('id')->get(['id']);
        $products = Product::query()->orderBy('id')->get(['id', 'selling_price', 'vat_rate']);

        if ($customers->isEmpty() || $products->isEmpty()) {
            return;
        }

        $faker = Factory::create('it_IT');
        $faker->seed(20260130);

        Carbon::setTestNow(Carbon::create(2026, 1, 1, 0, 0, 0));

        for ($i = 1; $i <= 10; $i++) {
            $customerId = (int) $customers->random()->id;
            $quoteDate = now()->addDays($i - 1)->toDateString();

            $quote = Quote::create([
                'customer_id' => $customerId,
                'quote_date' => $quoteDate,
                'total' => 0,
                'status' => $faker->randomElement(['draft', 'sent']),
            ]);

            $itemsCount = $faker->numberBetween(1, 6);
            $total = 0.0;

            $picked = $products->random(min($itemsCount, $products->count()));
            foreach ($picked as $product) {
                $qty = $faker->numberBetween(1, 5);
                $price = (float) ($product->selling_price ?? 0);
                $subtotal = round($qty * $price, 2);

                $quote->items()->create([
                    'product_id' => (int) $product->id,
                    'quantity' => $qty,
                    'price' => $price,
                    'vat_rate' => $product->vat_rate ?? 22.00,
                    'subtotal' => $subtotal,
                ]);

                $total += $subtotal;
            }

            $quote->update(['total' => round($total, 2)]);
        }

        Carbon::setTestNow();
    }
}
