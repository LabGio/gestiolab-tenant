<?php

namespace Database\Seeders;

use App\Models\Contact;
use App\Models\Customer;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class ContactSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        Customer::all()->each(function (Customer $customer) {
            $id = $customer->getKey();
            $n = (int) $id;

            Contact::create([
                'customer_id' => $id,
                'contact_type' => 'PRIMARY',
                'first_name' => 'Primary',
                'last_name' => 'Contact ' . $n,
                'email' => 'customer' . $n . '.primary@example.test',
                'phone' => '+39 100 000 ' . str_pad((string) $n, 3, '0', STR_PAD_LEFT),
                'mobile' => null,
                'position' => 'Owner',
                'is_default' => true,
                'notes' => null,
            ]);

            Contact::create([
                'customer_id' => $id,
                'contact_type' => 'SECONDARY',
                'first_name' => 'Secondary',
                'last_name' => 'Contact ' . $n,
                'email' => 'customer' . $n . '.secondary@example.test',
                'phone' => '+39 200 000 ' . str_pad((string) $n, 3, '0', STR_PAD_LEFT),
                'mobile' => null,
                'position' => 'Office',
                'is_default' => false,
                'notes' => null,
            ]);
        });
    }
}
