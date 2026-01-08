<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sku' => strtoupper(fake()->bothify('???-#####')),
            'barcode' => fake()->ean13(),
            'name' => fake()->words(3, true),
            'description' => fake()->sentence(),
            'cost_price' => fake()->randomFloat(2, 1, 500),
            'selling_price' => fake()->randomFloat(2, 10, 1500),
            'vat_rate' => fake()->randomElement([0, 4, 10, 22]),
            'stock' => fake()->numberBetween(0, 100),
            'category_id' => ProductCategory::inRandomOrder()->value('id'),
            'is_active' => (bool) fake()->randomElement([true, true, true, false]),
        ];
    }
}
