<?php

namespace Database\Seeders;

use App\Models\Ddt;
use App\Services\CreateInvoiceFromDdts;
use Illuminate\Database\Seeder;

class InvoiceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Prefer DDT created from orders so invoices will be linked to orders and enforce unique(order_id)
        $ddts = Ddt::query()
            ->whereNull('invoice_id')
            ->whereNotNull('order_id')
            ->with(['items.product'])
            ->inRandomOrder()
            ->limit(20)
            ->get();

        if ($ddts->isEmpty()) {
            return;
        }

        /** @var CreateInvoiceFromDdts $service */
        $service = app(CreateInvoiceFromDdts::class);

        foreach ($ddts as $ddt) {
            $service->execute([$ddt]);
        }
    }
}
