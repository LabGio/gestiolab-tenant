<?php

namespace Database\Seeders;

use App\Models\Ddt;
use App\Services\CreateInvoiceFromDdts;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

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
            ->orderBy('id')
            ->limit(10)
            ->get();

        if ($ddts->isEmpty()) {
            return;
        }

        Carbon::setTestNow(Carbon::create(2026, 1, 10, 0, 0, 0));

        /** @var CreateInvoiceFromDdts $service */
        $service = app(CreateInvoiceFromDdts::class);

        foreach ($ddts as $ddt) {
            $service->execute([$ddt]);
        }

        Carbon::setTestNow();
    }
}
