<?php

namespace Database\Factories;

use App\Models\Quote;
use App\Models\QuoteItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class QuoteItemFactory extends Factory
{
    protected $model = QuoteItem::class;

    public function definition(): array
    {
        $product = Product::query()->inRandomOrder()->first() ?? Product::factory()->create();
        $quantity = $this->faker->numberBetween(1, 10);
        $price = (float) ($product->selling_price ?? $this->faker->randomFloat(2, 1, 1000));
        $vat = $product->vat_rate ?? $this->faker->randomElement([0.00, 4.00, 10.00, 22.00]);

        return [
            'quote_id' => Quote::factory(),
            'product_id' => $product->id,
            'quantity' => $quantity,
            'price' => $price,
            'subtotal' => round($quantity * $price, 2),
            'vat_rate' => $vat,
        ];
    }
}
