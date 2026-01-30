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
        $categories = [
            ['name' => 'Assistenza', 'description' => 'Servizi di assistenza tecnica'],
            ['name' => 'Consulenza', 'description' => 'Consulenza e attività professionali'],
            ['name' => 'Software', 'description' => 'Licenze e software'],
            ['name' => 'Hardware', 'description' => 'Componenti e hardware'],
            ['name' => 'Rete', 'description' => 'Networking e connettività'],
            ['name' => 'Stampanti', 'description' => 'Stampanti e consumabili'],
            ['name' => 'Ricambi', 'description' => 'Ricambi e accessori'],
            ['name' => 'Varie', 'description' => 'Altri prodotti e servizi'],
        ];

        foreach ($categories as $category) {
            ProductCategory::firstOrCreate(
                ['name' => $category['name']],
                ['description' => $category['description'], 'parent_id' => null]
            );
        }
    }
}
