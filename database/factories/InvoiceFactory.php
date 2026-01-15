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
            'invoice_number' => sprintf('FAT%d-%06d', $year, $seq),
            'invoice_date' => $date->toDateString(),
            'total' => fake()->randomFloat(2, 10, 10000),
            'status' => fake()->randomElement(['draft', 'sent', 'paid']),
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
