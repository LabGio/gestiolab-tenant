<?php

namespace Database\Seeders;

use App\Models\Ddt;
use App\Models\Order;
use App\Services\CreateDdtFromOrder;
use Illuminate\Database\Seeder;

class DdtSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $orders = Order::query()->with(['items.product'])->inRandomOrder()->limit(30)->get();
        if ($orders->isEmpty()) {
            return;
        }

        /** @var CreateDdtFromOrder $service */
        $service = app(CreateDdtFromOrder::class);

        foreach ($orders as $order) {
            // ship all remaining quantities (default behavior)
            $service->execute($order, [], [
                'ddt_date' => ($order->order_date ? $order->order_date->copy() : now())->addDays(fake()->numberBetween(0, 10)),
                'status' => fake()->randomElement(['draft', 'sent', 'delivered']),
                'notes' => fake()->optional()->sentence(),
            ]);
        }
    }
}
