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
            'vat_number' => 'IT' . self::generateItalianVatDigits(),
            'tax_code' => fake()->optional()->bothify('????????????????'),
            'customer_type' => 'COMPANY',
            'status' => 'ACTIVE',
            'payment_terms' => fake()->numberBetween(0, 90),
            'credit_limit' => fake()->randomFloat(2, 0, 100000),
            'currency_code' => 'EUR',
            'notes' => fake()->optional()->sentence(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->optional()->phoneNumber(),
            'created_by' => null,
        ];
    }

    private static function generateItalianVatDigits(): string
    {
        // Italian VAT number: 11 digits, last is checksum
        // Checksum algorithm: sum odd positions + (2*even digits with -9 if >9), check digit = (10 - (sum % 10)) % 10
        $digits = '';
        for ($i = 0; $i < 10; $i++) {
            $digits .= (string) random_int(0, 9);
        }

        $sum = 0;
        for ($pos = 1; $pos <= 10; $pos++) {
            $d = (int) $digits[$pos - 1];
            if ($pos % 2 === 1) {
                $sum += $d;
            } else {
                $dbl = $d * 2;
                if ($dbl > 9) {
                    $dbl -= 9;
                }
                $sum += $dbl;
            }
        }

        $check = (10 - ($sum % 10)) % 10;
        return $digits . (string) $check;
    }
}
