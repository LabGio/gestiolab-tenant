<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

class InvoiceFactory extends Factory
{
    protected $model = Invoice::class;

    private static $index = 0;

    public function definition(): array
    {
        $base = Carbon::now()->subYear()->startOfDay();
        $date = $base->copy()->addDays(self::$index++);
        return [
            'customer_id' => Customer::query()->inRandomOrder()->value('id') ?? Customer::factory(),
            'invoice_date' => $date->toDateString(),
            'total' => fake()->randomFloat(2, 10, 10000),
            'status' => fake()->randomElement(['draft', 'sent', 'paid']),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
