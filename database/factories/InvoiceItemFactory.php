<?php

namespace Database\Factories;

use App\Models\InvoiceItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

class InvoiceItemFactory extends Factory
{
    protected $model = InvoiceItem::class;

    public function definition()
    {
        $product = Product::query()->inRandomOrder()->first() ?? Product::factory()->create();
        $quantity = $this->faker->numberBetween(1, 10);
        $price = $product->selling_price ?? $product->cost_price ?? 0;
        $vat = $product->vat_rate ?? 22.00;
        $subtotal = round($quantity * $price, 2);

        return [
            'product_id' => $product->id,
            'quantity' => $quantity,
            'price' => $price,
            'vat_rate' => $vat,
            'subtotal' => $subtotal,
        ];
    }
}
