<?php

namespace Database\Seeders;

use App\Models\CodiceIva;
use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\PianoDeiConti;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;

class DbV1AccountingSeeder extends Seeder
{
    public function run(): void
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        $rows = [
            ['id' => 1, 'code' => 'A', 'name' => 'ATTIVO', 'type' => 'asset', 'level' => 1, 'parent_id' => null],
            ['id' => 2, 'code' => 'P', 'name' => 'PASSIVO', 'type' => 'liability', 'level' => 1, 'parent_id' => null],
            ['id' => 3, 'code' => 'C', 'name' => 'COSTI', 'type' => 'expense', 'level' => 1, 'parent_id' => null],
            ['id' => 4, 'code' => 'R', 'name' => 'RICAVI', 'type' => 'revenue', 'level' => 1, 'parent_id' => null],
            ['id' => 10, 'code' => 'A.C', 'name' => 'Attivo circolante', 'type' => 'asset', 'level' => 2, 'parent_id' => 1],
            ['id' => 11, 'code' => 'A.C.1', 'name' => 'Crediti', 'type' => 'asset', 'level' => 3, 'parent_id' => 10],
            ['id' => 12, 'code' => 'A.C.1.1', 'name' => 'Clienti Italia', 'type' => 'asset', 'level' => 4, 'parent_id' => 11, 'system_key' => 'customer_receivable'],
            ['id' => 13, 'code' => 'A.C.1.2', 'name' => 'Clienti UE', 'type' => 'asset', 'level' => 4, 'parent_id' => 11],
            ['id' => 20, 'code' => 'A.C.2', 'name' => 'Liquidita', 'type' => 'asset', 'level' => 3, 'parent_id' => 10],
            ['id' => 21, 'code' => 'A.C.2.1', 'name' => 'Cassa', 'type' => 'asset', 'level' => 4, 'parent_id' => 20, 'system_key' => 'cash'],
            ['id' => 22, 'code' => 'A.C.2.2', 'name' => 'Banca', 'type' => 'asset', 'level' => 4, 'parent_id' => 20, 'system_key' => 'bank'],
            ['id' => 23, 'code' => 'A.C.2.3', 'name' => 'PayPal', 'type' => 'asset', 'level' => 4, 'parent_id' => 20],
            ['id' => 30, 'code' => 'A.C.3', 'name' => 'IVA', 'type' => 'asset', 'level' => 3, 'parent_id' => 10],
            ['id' => 31, 'code' => 'A.C.3.1', 'name' => 'IVA credito 22%', 'type' => 'asset', 'level' => 4, 'parent_id' => 30, 'system_key' => 'vat_credit'],
            ['id' => 32, 'code' => 'A.C.3.2', 'name' => 'IVA credito 10%', 'type' => 'asset', 'level' => 4, 'parent_id' => 30],
            ['id' => 100, 'code' => 'P.D', 'name' => 'Debiti', 'type' => 'liability', 'level' => 2, 'parent_id' => 2],
            ['id' => 101, 'code' => 'P.D.1', 'name' => 'Fornitori', 'type' => 'liability', 'level' => 3, 'parent_id' => 100, 'system_key' => 'supplier_payable'],
            ['id' => 102, 'code' => 'P.D.2', 'name' => 'Debiti tributari', 'type' => 'liability', 'level' => 3, 'parent_id' => 100],
            ['id' => 103, 'code' => 'P.D.3', 'name' => 'IVA debito 22%', 'type' => 'liability', 'level' => 3, 'parent_id' => 100, 'system_key' => 'vat_debit'],
            ['id' => 200, 'code' => 'C.M', 'name' => 'Acquisti', 'type' => 'expense', 'level' => 2, 'parent_id' => 3],
            ['id' => 201, 'code' => 'C.M.1', 'name' => 'Acquisto merci', 'type' => 'expense', 'level' => 3, 'parent_id' => 200, 'system_key' => 'purchases_expense'],
            ['id' => 210, 'code' => 'C.S', 'name' => 'Servizi', 'type' => 'expense', 'level' => 2, 'parent_id' => 3],
            ['id' => 211, 'code' => 'C.S.1', 'name' => 'Consulenze', 'type' => 'expense', 'level' => 3, 'parent_id' => 210],
            ['id' => 212, 'code' => 'C.S.2', 'name' => 'Trasporti', 'type' => 'expense', 'level' => 3, 'parent_id' => 210],
            ['id' => 213, 'code' => 'C.S.3', 'name' => 'Telefonia', 'type' => 'expense', 'level' => 3, 'parent_id' => 210],
            ['id' => 300, 'code' => 'R.V', 'name' => 'Vendite', 'type' => 'revenue', 'level' => 2, 'parent_id' => 4],
            ['id' => 301, 'code' => 'R.V.1', 'name' => 'Vendite Italia 22%', 'type' => 'revenue', 'level' => 3, 'parent_id' => 300, 'system_key' => 'sales_revenue'],
            ['id' => 302, 'code' => 'R.V.2', 'name' => 'Vendite UE', 'type' => 'revenue', 'level' => 3, 'parent_id' => 300],
        ];

        $childrenByParent = collect($rows)
            ->filter(fn (array $row) => !empty($row['parent_id']))
            ->groupBy('parent_id')
            ->map(fn ($items) => $items->count())
            ->all();

        $mappedAccounts = [];

        foreach ($rows as $row) {
            $parent = $row['parent_id'] ? ($mappedAccounts[$row['parent_id']] ?? null) : null;
            $account = Conto::query()->updateOrCreate(
                [
                    'piano_dei_conti_id' => $piano->id,
                    'code' => $row['code'],
                ],
                [
                    'parent_id' => $parent?->id,
                    'name' => $row['name'],
                    'description' => $row['name'],
                    'type' => $row['type'],
                    'level' => $row['level'],
                    'system_key' => $row['system_key'] ?? null,
                    'is_postable' => !array_key_exists($row['id'], $childrenByParent),
                    'is_active' => true,
                ]
            );

            $mappedAccounts[$row['id']] = $account;
        }

        $vatCodes = [
            [
                'code' => 'IVA22V',
                'description' => 'Vendita 22%',
                'rate' => 22,
                'nature' => null,
                'scope' => 'sale',
                'conto_iva_debito_id' => $mappedAccounts[103]->id,
                'conto_vendite_id' => $mappedAccounts[301]->id,
            ],
            [
                'code' => 'IVA22A',
                'description' => 'Acquisto 22%',
                'rate' => 22,
                'nature' => null,
                'scope' => 'purchase',
                'conto_iva_credito_id' => $mappedAccounts[31]->id,
                'conto_acquisti_id' => $mappedAccounts[201]->id,
            ],
            [
                'code' => 'IVA10A',
                'description' => 'Acquisto 10%',
                'rate' => 10,
                'nature' => null,
                'scope' => 'purchase',
                'conto_iva_credito_id' => $mappedAccounts[32]->id,
                'conto_acquisti_id' => $mappedAccounts[201]->id,
            ],
            [
                'code' => 'N3.5',
                'description' => 'Dichiarazione intento',
                'rate' => 0,
                'nature' => 'N3.5',
                'scope' => 'sale',
                'conto_vendite_id' => $mappedAccounts[302]->id,
            ],
            [
                'code' => 'RC',
                'description' => 'Reverse charge',
                'rate' => 0,
                'nature' => 'N6',
                'scope' => 'reverse_charge',
                'conto_iva_debito_id' => $mappedAccounts[103]->id,
                'conto_iva_credito_id' => $mappedAccounts[31]->id,
                'conto_acquisti_id' => $mappedAccounts[201]->id,
            ],
        ];

        foreach ($vatCodes as $vatCode) {
            CodiceIva::query()->updateOrCreate(
                ['code' => $vatCode['code']],
                array_merge($vatCode, [
                    'detraibilita_percent' => 100,
                    'is_active' => true,
                ])
            );
        }

        $defaultVatMap = [
            'R.V.1' => 'IVA22V',
            'C.M.1' => 'IVA22A',
        ];

        foreach ($defaultVatMap as $accountCode => $vatCode) {
            $account = Conto::query()
                ->where('piano_dei_conti_id', $piano->id)
                ->where('code', $accountCode)
                ->first();

            $vat = CodiceIva::query()->where('code', $vatCode)->first();

            if ($account && $vat) {
                $account->default_codice_iva_id = $vat->id;
                $account->save();
            }
        }
    }
}
