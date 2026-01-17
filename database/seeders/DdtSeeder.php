<?php

namespace Database\Seeders;

use App\Models\Ddt;
use App\Models\Order;
use App\Services\CreateDdtFromOrder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DdtSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $orders = Order::query()->with(['items.product'])->orderBy('id')->limit(10)->get();
        if ($orders->isEmpty()) {
            return;
        }

        Carbon::setTestNow(Carbon::create(2026, 1, 1, 0, 0, 0));

        /** @var CreateDdtFromOrder $service */
        $service = app(CreateDdtFromOrder::class);

        foreach ($orders as $order) {
            // ship all remaining quantities (default behavior)
            $service->execute($order, [], [
                'ddt_date' => ($order->order_date ? $order->order_date->copy() : now())->addDays(1),
                'status' => 'draft',
                'notes' => null,
            ]);
        }

        Carbon::setTestNow();
    }
}
