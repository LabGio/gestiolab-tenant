<?php

namespace Database\Seeders;

use App\Models\PaymentMethod;
use Illuminate\Database\Seeder;

class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            [
                'method_type' => 'RIMESSA_DIRETTA',
                'installment_plan' => null,
                'due_reference' => null,
                'additional_days' => null,
                'is_active' => true,
            ],
            [
                'method_type' => 'BONIFICO',
                'installment_plan' => '30',
                'due_reference' => 'DT',
                'additional_days' => null,
                'is_active' => true,
            ],
            [
                'method_type' => 'BONIFICO',
                'installment_plan' => '30',
                'due_reference' => 'FM',
                'additional_days' => null,
                'is_active' => true,
            ],
            [
                'method_type' => 'BONIFICO',
                'installment_plan' => '30',
                'due_reference' => 'FM',
                'additional_days' => 10,
                'is_active' => true,
            ],
            [
                'method_type' => 'ASSEGNO',
                'installment_plan' => '60',
                'due_reference' => 'FM',
                'additional_days' => null,
                'is_active' => true,
            ],
            [
                'method_type' => 'RIBA',
                'installment_plan' => '30/60',
                'due_reference' => 'FM',
                'additional_days' => null,
                'is_active' => true,
            ],
        ];

        foreach ($defaults as $attributes) {
            PaymentMethod::updateOrCreate(
                ['code' => PaymentMethod::buildCode($attributes)],
                [
                    'name' => PaymentMethod::buildName($attributes),
                    'method_type' => $attributes['method_type'],
                    'installment_plan' => $attributes['installment_plan'],
                    'due_reference' => $attributes['due_reference'],
                    'additional_days' => $attributes['additional_days'],
                    'is_active' => $attributes['is_active'],
                ]
            );
        }
    }
}
