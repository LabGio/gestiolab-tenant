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

            // Always create a billing address
            Address::factory()->create([
                'customer_id' => $id,
                'address_type' => 'BILLING',
                'is_default' => true,
            ]);

            // Always create at least one additional address
            Address::factory()->create([
                'customer_id' => $id,
                'address_type' => 'SHIPPING',
                'is_default' => false,
            ]);
        });
    }
}
