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
        $quantity = $this->faker->numberBetween(1, 10);
        $price = $this->faker->randomFloat(2, 1, 1000);
        $vat = $this->faker->randomElement([0.00, 4.00, 10.00, 22.00]);

        return [
            'quote_id' => Quote::factory(),
            'product_id' => Product::factory(),
            'quantity' => $quantity,
            'price' => $price,
            'subtotal' => round($quantity * $price, 2),
            'vat_rate' => $vat,
        ];
    }
}
