<?php

namespace Database\Factories;

use App\Models\CompanySetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\CompanyAddress>
 */
class CompanyAddressFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function configure(): static
    {
        return $this->afterMaking(function (\App\Models\CompanyAddress $address): void {
            if ($address->tenant_id === null) {
                $address->tenant_id = CompanySetting::findOrFail($address->company_setting_id)->tenant_id;
            }
        });
    }

    public function definition(): array
    {
        $provinces = ['MI', 'RM', 'TO', 'NA', 'FI', 'BO', 'VE', 'GE', 'PA', 'BA'];
        $types = ['legal', 'operational', 'warehouse', 'administrative', 'billing', 'shipping', 'other'];

        return [
            'company_setting_id' => CompanySetting::factory(),
            'type' => fake()->randomElement($types),
            'label' => fake()->optional()->words(3, true),
            'address' => fake()->streetAddress(),
            'address_line_2' => fake()->optional(0.3)->secondaryAddress(),
            'city' => fake()->city(),
            'province' => fake()->randomElement($provinces),
            'postal_code' => fake()->postcode(),
            'country' => 'IT',
            'phone' => fake()->optional()->phoneNumber(),
            'email' => fake()->optional()->email(),
            'is_default' => false,
            'is_active' => true,
            'notes' => fake()->optional()->sentence(),
        ];
    }

    /**
     * Indicate that this is the default address.
     */
    public function default(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_default' => true,
        ]);
    }

    /**
     * Indicate that this is a legal address.
     */
    public function legal(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'legal',
            'label' => 'Sede Legale',
        ]);
    }

    /**
     * Indicate that this is an operational address.
     */
    public function operational(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'operational',
            'label' => 'Sede Operativa',
        ]);
    }

    /**
     * Indicate that this is a warehouse address.
     */
    public function warehouse(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'warehouse',
            'label' => 'Magazzino',
        ]);
    }
}
