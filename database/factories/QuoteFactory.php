<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Quote;
use App\Models\QuoteItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

class QuoteFactory extends Factory
{
    private static $index = 0;

    public function definition(): array
    {
        $base = Carbon::now()->subYear()->startOfDay();
        $date = $base->copy()->addDays(self::$index++);
        return [
            'customer_id' => Customer::query()->inRandomOrder()->value('id') ?? Customer::factory(),
            'quote_date' => $date->toDateString(),

            'total' => fake()->randomFloat(2, 100, 10000),
            'status' => fake()->randomElement(['draft', 'sent', 'accepted', 'rejected']),
        ];
    }


}
