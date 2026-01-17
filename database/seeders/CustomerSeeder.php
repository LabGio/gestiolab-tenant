<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        for ($i = 1; $i <= 50; $i++) {
            Customer::create([
                'customer_code' => sprintf('CUST-%05d', $i),
                'company_name' => 'Customer ' . $i,
                'vat_number' => 'IT' . str_pad((string) $i, 11, '0', STR_PAD_LEFT),
                'tax_code' => null,
                'customer_type' => 'COMPANY',
                'status' => 'ACTIVE',
                'payment_terms' => 30,
                'credit_limit' => 0,
                'currency_code' => 'EUR',
                'notes' => null,
                'email' => 'customer' . $i . '@example.test',
                'phone' => '+39 000 000 ' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'created_by' => null,
            ]);
        }
    }
}
