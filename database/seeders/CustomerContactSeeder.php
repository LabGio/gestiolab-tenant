<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerContact;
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
        Customer::all()->each(function (Customer $customer) {
            $id = $customer->getKey();

            // Primary contact
            CustomerContact::factory()->create([
                'customer_id' => $id,
                'contact_type' => 'PRIMARY',
                'is_default' => true,
            ]);

            // Additional contacts
            if (fake()->boolean(40)) {
                CustomerContact::factory()->count(1 + fake()->numberBetween(0,2))->create([
                    'customer_id' => $id,
                    'contact_type' => 'SECONDARY',
                ]);
            }
        });
    }
}
