<?php

namespace Database\Factories;

use App\Models\QuoteItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class QuoteItemFactory extends Factory
{
    public function definition(): array
    {
        $product = Product::factory()->create();
        $quantity = fake()->numberBetween(1, 10);
        $price = $product->selling_price ?? $product->cost_price ?? 0;
        $subtotal = $quantity * $price;

        return [
            'product_id' => $product->id,
            'quantity' => $quantity,
            'price' => $price,
            'subtotal' => $subtotal,
            'vat_rate' => $product->vat_rate ?? 22.00,
        ];
    }
}
