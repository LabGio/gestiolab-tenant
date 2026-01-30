<?php

namespace Database\Seeders;

use App\Models\Customer;
use Faker\Factory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CustomerSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Factory::create('it_IT');
        $faker->seed(20260130);

        for ($i = 1; $i <= 50; $i++) {
            $firstName = $faker->firstName();
            $lastName = $faker->lastName();

            // For PRIVATE customers we reuse company_name as a display name
            $displayName = trim($firstName . ' ' . $lastName);

            Customer::create([
                'customer_code' => sprintf('CUST-%05d', $i),
                'company_name' => $displayName,
                'vat_number' => null,
                'tax_code' => Str::upper($faker->bothify('????????????????')),
                'customer_type' => 'PRIVATE',
                'status' => 'ACTIVE',
                'payment_terms' => $faker->randomElement([30, 60]),
                'credit_limit' => 0,
                'currency_code' => 'EUR',
                'notes' => $faker->boolean(20) ? $faker->sentence() : null,
                'email' => $faker->unique()->safeEmail(),
                'phone' => $faker->boolean(80) ? ('+39 ' . $faker->numerify('0## #######')) : null,
                'created_by' => null,
            ]);
        }
    }
}
