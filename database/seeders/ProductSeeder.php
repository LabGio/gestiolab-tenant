<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductCategory;
use Faker\Factory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ProductSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categoryIds = ProductCategory::query()->pluck('id')->all();
        if (empty($categoryIds)) {
            return;
        }

        $faker = Factory::create('it_IT');
        $faker->seed(20260130);

        $vatRates = [22.00, 10.00, 4.00, 0.00];

        for ($i = 1; $i <= 100; $i++) {
            $selling = round($faker->randomFloat(2, 5, 500), 2);
            $cost = round($selling * $faker->randomFloat(2, 0.55, 0.90), 2);

            $name = Str::title($faker->unique()->words($faker->numberBetween(2, 4), true));

            Product::create([
                'sku' => sprintf('SKU-%06d', $i),
                'barcode' => (string) $faker->unique()->ean13(),
                'name' => $name,
                'description' => $faker->sentence(10),
                'cost_price' => $cost,
                'selling_price' => $selling,
                'vat_rate' => $vatRates[array_rand($vatRates)],
                'stock' => $faker->numberBetween(0, 250),
                'category_id' => $categoryIds[array_rand($categoryIds)],
                'is_active' => true,
            ]);
        }
    }
}
