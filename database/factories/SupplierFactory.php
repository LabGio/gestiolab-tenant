<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Supplier>
 */
class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    public function definition(): array
    {
        return [
            'company_name' => fake()->company(),
            'vat_number' => (string) fake()->optional()->numerify('IT###########'),
            'tax_code' => fake()->optional()->bothify('????????????????'),
            'address' => fake()->optional()->address(),
            'email' => fake()->optional()->safeEmail(),
            'phone' => fake()->optional()->phoneNumber(),
            'payment_terms' => 30,
            'status' => 'ACTIVE',
            'notes' => null,
        ];
    }
}
