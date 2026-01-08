<?php

namespace Database\Seeders;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class InvoiceSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Invoice::factory(10)->create()->each(function ($invoice) {
            InvoiceItem::factory(fake()->numberBetween(1, 5))->create([
                'invoice_id' => $invoice->id,
            ]);
        });
    }
}
