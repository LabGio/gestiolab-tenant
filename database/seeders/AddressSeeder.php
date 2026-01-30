<?php

namespace Database\Seeders;

use App\Models\Address;
use App\Models\Customer;
use Faker\Factory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class AddressSeeder extends Seeder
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

            $province = $faker->stateAbbr();
            $province = $province ? substr($province, 0, 2) : null;

            Address::create([
                'customer_id' => $customerId,
                'address_type' => 'BILLING',
                'is_default' => true,
                'street' => $faker->streetName(),
                'street_number' => $faker->buildingNumber(),
                'additional_info' => null,
                'zip_code' => $faker->postcode(),
                'city' => $faker->city(),
                'province' => $province,
                'country_code' => 'IT',
                'is_foreign_address' => false,
                'notes' => null,
            ]);

            Address::create([
                'customer_id' => $customerId,
                'address_type' => 'SHIPPING',
                'is_default' => false,
                'street' => $faker->streetName(),
                'street_number' => $faker->buildingNumber(),
                'additional_info' => $faker->boolean(20) ? $faker->secondaryAddress() : null,
                'zip_code' => $faker->postcode(),
                'city' => $faker->city(),
                'province' => $province,
                'country_code' => 'IT',
                'is_foreign_address' => false,
                'notes' => null,
            ]);
        });
    }
}
