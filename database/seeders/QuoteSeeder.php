<?php

namespace Database\Seeders;

use App\Models\Quote;
use App\Models\QuoteItem;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class QuoteSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Quote::factory(20)->create()->each(function ($quote) {
            QuoteItem::factory(fake()->numberBetween(1, 5))->create([
                'quote_id' => $quote->id,
            ]);
        });
    }
}
