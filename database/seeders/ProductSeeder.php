<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\ProductCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $categories = ProductCategory::query()->get(['id']);
        if ($categories->isEmpty()) {
            return;
        }

        $globalIndex = 1;
        foreach ($categories as $categoryIndex => $category) {
            $catNumber = (int) $categoryIndex + 1;

            for ($i = 1; $i <= 20; $i++) {
                $n = $globalIndex;
                $globalIndex++;

                Product::create([
                    'sku' => sprintf('SKU-%04d', $n),
                    'barcode' => str_pad((string) $n, 13, '0', STR_PAD_LEFT),
                    'name' => sprintf('Prodotto %d-%02d', $catNumber, $i),
                    'description' => sprintf('Prodotto %d-%02d', $catNumber, $i),
                    'cost_price' => number_format(5 + $n, 2, '.', ''),
                    'selling_price' => number_format(10 + ($n * 2), 2, '.', ''),
                    'vat_rate' => 22.00,
                    'stock' => 100,
                    'category_id' => $category->id,
                    'is_active' => true,
                ]);
            }
        }
    }
}
