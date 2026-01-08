<?php

namespace Database\Seeders;

use App\Models\Ddt;
use App\Models\DdtItem;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DdtSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Ddt::factory(10)->create()->each(function ($ddt) {
            DdtItem::factory(fake()->numberBetween(1, 5))->create([
                'ddt_id' => $ddt->id,
            ]);
        });
    }
}
