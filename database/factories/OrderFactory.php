<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    private static $index = 0;
    private static $yearSeq = [];

    public function definition(): array
    {
        // start one year ago and increment one day per created factory
        $base = Carbon::now()->subYear()->startOfDay();
        $date = $base->copy()->addDays(self::$index++);
        $year = $date->year;

        if (!isset(self::$yearSeq[$year])) {
            self::$yearSeq[$year] = 0;
        }
        $seq = ++self::$yearSeq[$year];

        return [
            'customer_id' => Customer::query()->inRandomOrder()->value('id') ?? Customer::factory(),
            'order_number' => sprintf('ORD%d-%06d', $year, $seq),
            'order_date' => $date->toDateString(),
            'total' => fake()->randomFloat(2, 10, 10000),
            'status' => fake()->randomElement(['pending', 'processing', 'shipped', 'delivered']),
        ];
    }
}
