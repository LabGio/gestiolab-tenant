<?php

namespace Database\Seeders;

use App\Models\Address;
use App\Models\Customer;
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
        Customer::all()->each(function (Customer $customer) {
            $id = $customer->getKey();

            $n = (int) $customer->getKey();

            // Always create a billing address
            Address::create([
                'customer_id' => $id,
                'address_type' => 'BILLING',
                'is_default' => true,
                'street' => 'Via Cliente ' . $n,
                'street_number' => (string) $n,
                'additional_info' => null,
                'zip_code' => str_pad((string) $n, 5, '0', STR_PAD_LEFT),
                'city' => 'City ' . $n,
                'province' => 'MI',
                'country_code' => 'IT',
                'is_foreign_address' => false,
                'notes' => null,
            ]);

            // Always create at least one additional address
            Address::create([
                'customer_id' => $id,
                'address_type' => 'SHIPPING',
                'is_default' => false,
                'street' => 'Via Spedizioni ' . $n,
                'street_number' => (string) ($n + 1000),
                'additional_info' => null,
                'zip_code' => str_pad((string) ($n + 1000), 5, '0', STR_PAD_LEFT),
                'city' => 'City ' . $n,
                'province' => 'MI',
                'country_code' => 'IT',
                'is_foreign_address' => false,
                'notes' => null,
            ]);
        });
    }
}
