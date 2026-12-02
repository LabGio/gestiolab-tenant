<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesCase;
use App\Support\TenantTransitionLock;
use Faker\Factory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class SalesAgentDemoSeeder extends Seeder
{
    public function run(): void
    {
        app(TenantTransitionLock::class)->checkBusinessOperation();
        if (!Schema::hasTable('agents') || !Schema::hasTable('sales_cases')) {
            return;
        }

        $customers = Customer::query()->orderBy('id')->take(10)->get();
        $products = Product::query()->where('is_active', true)->orderBy('id')->take(10)->get();

        if ($customers->isEmpty()) {
            return;
        }

        $faker = Factory::create('it_IT');
        $faker->seed(20260501);

        $agents = collect([
            [
                'name' => 'Marco Ferri',
                'email' => 'marco.ferri@gestiolab.demo',
                'phone' => '+39 340 1002001',
                'notes' => 'Agente senior area nord.',
            ],
            [
                'name' => 'Laura Conti',
                'email' => 'laura.conti@gestiolab.demo',
                'phone' => '+39 340 1002002',
                'notes' => 'Agente area centro-sud e clienti strategici.',
            ],
        ])->map(function (array $payload) {
            return Agent::query()->updateOrCreate(
                ['email' => $payload['email']],
                [
                    'name' => $payload['name'],
                    'password' => Hash::make('Password!123'),
                    'phone' => $payload['phone'],
                    'notes' => $payload['notes'],
                    'is_active' => true,
                ]
            );
        })->values();

        $statuses = [
            SalesCase::STATUS_PENDING,
            SalesCase::STATUS_PENDING,
            SalesCase::STATUS_ACCEPTED,
            SalesCase::STATUS_IN_PROGRESS,
            SalesCase::STATUS_IN_PROGRESS,
            SalesCase::STATUS_ON_HOLD,
            SalesCase::STATUS_WON,
            SalesCase::STATUS_WON,
            SalesCase::STATUS_LOST,
            SalesCase::STATUS_LOST,
        ];

        $titles = [
            'Proposta nuovo gestionale cloud',
            'Upgrade licenze postazioni ufficio',
            'Rinnovo contratto assistenza premium',
            'Vendita modulo contabilita avanzata',
            'Attivazione modulo produzione',
            'Offerta hardware per reparto tecnico',
            'Pacchetto formazione utenti finali',
            'Estensione CRM commerciale',
            'Sostituzione infrastruttura backup',
            'Migrazione dati e onboarding',
        ];

        for ($index = 0; $index < 10; $index++) {
            $status = $statuses[$index];
            $agent = $agents[$index % $agents->count()];
            $customer = $customers[$index % $customers->count()];
            $product = $products->isNotEmpty() ? $products[$index % $products->count()] : null;
            $acceptedAt = in_array($status, [
                SalesCase::STATUS_ACCEPTED,
                SalesCase::STATUS_IN_PROGRESS,
                SalesCase::STATUS_ON_HOLD,
                SalesCase::STATUS_WON,
                SalesCase::STATUS_LOST,
            ], true) ? now()->subDays(14 - $index) : null;
            $closedAt = in_array($status, [SalesCase::STATUS_WON, SalesCase::STATUS_LOST], true)
                ? now()->subDays(max(1, 5 - ($index % 3)))
                : null;

            SalesCase::query()->updateOrCreate(
                ['title' => $titles[$index], 'customer_id' => $customer->id],
                [
                    'agent_id' => $agent->id,
                    'product_id' => $product?->id,
                    'description' => $faker->sentence(12),
                    'internal_notes' => 'Pratica demo generata dal seeder per test e presentazioni.',
                    'agent_notes' => $status === SalesCase::STATUS_PENDING ? null : $faker->sentence(10),
                    'status' => $status,
                    'priority' => ['bassa', 'media', 'alta'][$index % 3],
                    'result_reason' => match ($status) {
                        SalesCase::STATUS_WON => 'Cliente convertito con offerta approvata',
                        SalesCase::STATUS_LOST => 'Budget insufficiente o scelta concorrente',
                        SalesCase::STATUS_ON_HOLD => 'In attesa conferma interna del cliente',
                        default => null,
                    },
                    'expected_value' => 850 + ($index * 275),
                    'accepted_at' => $acceptedAt,
                    'closed_at' => $closedAt,
                    'last_outcome_at' => $closedAt,
                    'created_by' => null,
                    'updated_by' => null,
                ]
            );
        }
    }
}
