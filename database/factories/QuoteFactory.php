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
    private static $yearSeq = [];

    public function definition(): array
    {
        $base = Carbon::now()->subYear()->startOfDay();
        $date = $base->copy()->addDays(self::$index++);
        $year = $date->year;

        if (!isset(self::$yearSeq[$year])) {
            self::$yearSeq[$year] = 0;
        }
        $seq = ++self::$yearSeq[$year];

        return [
            'customer_id' => Customer::query()->inRandomOrder()->value('id') ?? Customer::factory(),
            'quote_number' => sprintf('QUO%d-%06d', $year, $seq),
            'quote_date' => $date->toDateString(),

            'total' => fake()->randomFloat(2, 100, 10000),
            'status' => fake()->randomElement(['draft', 'sent', 'accepted', 'rejected']),
        ];
    }


}
