<?php

namespace Database\Factories;

use App\Models\Address;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Address>
 */
class AddressFactory extends Factory
{
    protected $model = Address::class;

    public function definition(): array
    {
        return [
            'address_type' => fake()->randomElement(['BILLING','SHIPPING','LEGAL','OPERATIVE']),
            'is_default' => false,
            'street' => fake()->streetName(),
            'street_number' => fake()->buildingNumber(),
            'additional_info' => fake()->optional()->secondaryAddress(),
            'zip_code' => fake()->postcode(),
            'city' => fake()->city(),
            'province' => strtoupper(fake()->bothify('??')),
            'country_code' => 'IT',
            'is_foreign_address' => false,
            'notes' => fake()->optional()->sentence(),
        ];
    }
}
