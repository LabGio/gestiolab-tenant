<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerContact;
use Faker\Factory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CustomerContactSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Factory::create('it_IT');
        $faker->seed(20260130);

        Customer::query()->orderBy('id')->get()->each(function (Customer $customer) use ($faker) {
            $customerId = (int) $customer->getKey();

            $firstName = $faker->firstName();
            $lastName = $faker->lastName();

            CustomerContact::create([
                'customer_id' => $customerId,
                'contact_type' => 'PRIMARY',
                'first_name' => $firstName,
                'last_name' => $lastName,
                'email' => $faker->unique()->safeEmail(),
                'phone' => $faker->boolean(70) ? ('+39 ' . $faker->numerify('0## #######')) : null,
                'mobile' => $faker->boolean(50) ? ('+39 ' . $faker->numerify('3## #######')) : null,
                'position' => $faker->randomElement(['Titolare', 'Amministrazione', 'Ufficio', 'IT']),
                'is_default' => true,
                'notes' => null,
            ]);

            if ($faker->boolean(70)) {
                CustomerContact::create([
                    'customer_id' => $customerId,
                    'contact_type' => 'SECONDARY',
                    'first_name' => $faker->firstName(),
                    'last_name' => $faker->lastName(),
                    'email' => $faker->unique()->safeEmail(),
                    'phone' => $faker->boolean(60) ? ('+39 ' . $faker->numerify('0## #######')) : null,
                    'mobile' => $faker->boolean(40) ? ('+39 ' . $faker->numerify('3## #######')) : null,
                    'position' => $faker->randomElement(['Ufficio', 'Acquisti', 'Tecnico']),
                    'is_default' => false,
                    'notes' => null,
                ]);
            }
        });
    }
}
