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
        for ($i = 1; $i <= 5; $i++) {
            ProductCategory::create([
                'name' => 'Categoria ' . $i,
                'description' => 'Categoria ' . $i,
                'parent_id' => null,
            ]);
        }
    }
}
