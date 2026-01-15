<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Ddt;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

class DdtFactory extends Factory
{
    protected $model = Ddt::class;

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
            'ddt_number' => sprintf('DDT%d-%06d', $year, $seq),
            'ddt_date' => $date->toDateString(),
            'total' => fake()->randomFloat(2, 10, 10000),
            'status' => fake()->randomElement(['draft', 'sent', 'delivered']),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
