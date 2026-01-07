<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_code' => fake()->unique()->bothify('CUST-#####'),
            'company_name' => fake()->company(),
            'vat_number' => fake()->optional()->bothify('IT##########'),
            'tax_code' => fake()->optional()->bothify('??????????????'),
            'customer_type' => fake()->randomElement(['COMPANY','FREELANCE','PRIVATE']),
            'status' => fake()->randomElement(['ACTIVE','INACTIVE','SUSPENDED']),
            'payment_terms' => fake()->numberBetween(0,90),
            'credit_limit' => fake()->randomFloat(2, 0, 100000),
            'currency_code' => 'EUR',
            'notes' => fake()->optional()->sentence(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->optional()->phoneNumber(),
            'created_by' => null,
        ];
    }
}
