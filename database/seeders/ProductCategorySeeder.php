<?php

namespace Database\Seeders;

use App\Models\ProductCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ProductCategorySeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // Create some top-level categories
        $parents = ProductCategory::factory()->count(6)->create();

        // For each parent, create some children
        foreach ($parents as $parent) {
            ProductCategory::factory()->count(rand(0, 3))->create([
                'parent_id' => $parent->id,
            ]);
        }
    }
}
