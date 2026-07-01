<?php

namespace Database\Seeders;

use App\Models\CodiceIva;
use App\Models\Conto;
use App\Models\PianoDeiConti;
use Illuminate\Database\Seeder;

class BaseAccountingVatCodesSeeder extends Seeder
{
    /**
     * @param array<string, Conto> $accounts
     */
    public function seedFor(PianoDeiConti $piano, array $accounts): void
    {
        $definitions = [
            [
                'code' => 'IVA22V',
                'description' => 'Vendite Italia 22%',
                'rate' => 22,
                'nature' => null,
                'scope' => CodiceIva::SCOPE_SALE,
                'special_rule' => CodiceIva::SPECIAL_RULE_ORDINARY,
                'conto_vendite_id' => $accounts['0400100001']->id,
                'conto_iva_debito_id' => $accounts['0200200001']->id,
                'detraibilita_percent' => 100,
            ],
            [
                'code' => 'IVA10V',
                'description' => 'Vendite agevolate 10%',
                'rate' => 10,
                'nature' => null,
                'scope' => CodiceIva::SCOPE_SALE,
                'special_rule' => CodiceIva::SPECIAL_RULE_ORDINARY,
                'conto_vendite_id' => $accounts['0400200001']->id,
                'conto_iva_debito_id' => $accounts['0200200001']->id,
                'detraibilita_percent' => 100,
            ],
            [
                'code' => 'IVA4V',
                'description' => 'Vendite agevolate 4%',
                'rate' => 4,
                'nature' => null,
                'scope' => CodiceIva::SCOPE_SALE,
                'special_rule' => CodiceIva::SPECIAL_RULE_ORDINARY,
                'conto_vendite_id' => $accounts['0400200001']->id,
                'conto_iva_debito_id' => $accounts['0200200001']->id,
                'detraibilita_percent' => 100,
            ],
            [
                'code' => 'IVA22A',
                'description' => 'Acquisti 22%',
                'rate' => 22,
                'nature' => null,
                'scope' => CodiceIva::SCOPE_PURCHASE,
                'special_rule' => CodiceIva::SPECIAL_RULE_ORDINARY,
                'conto_acquisti_id' => $accounts['0300100001']->id,
                'conto_iva_credito_id' => $accounts['0100300001']->id,
                'conto_indetraibile_id' => $accounts['0300300002']->id,
                'detraibilita_percent' => 100,
            ],
            [
                'code' => 'IVA10A',
                'description' => 'Acquisti 10%',
                'rate' => 10,
                'nature' => null,
                'scope' => CodiceIva::SCOPE_PURCHASE,
                'special_rule' => CodiceIva::SPECIAL_RULE_ORDINARY,
                'conto_acquisti_id' => $accounts['0300100002']->id,
                'conto_iva_credito_id' => $accounts['0100300001']->id,
                'conto_indetraibile_id' => $accounts['0300300002']->id,
                'detraibilita_percent' => 100,
            ],
            [
                'code' => 'IVA22A50',
                'description' => 'Acquisti 22% detraibilità 50%',
                'rate' => 22,
                'nature' => null,
                'scope' => CodiceIva::SCOPE_PURCHASE,
                'special_rule' => CodiceIva::SPECIAL_RULE_ORDINARY,
                'conto_acquisti_id' => $accounts['0300300001']->id,
                'conto_iva_credito_id' => $accounts['0100300001']->id,
                'conto_indetraibile_id' => $accounts['0300300002']->id,
                'detraibilita_percent' => 50,
            ],
            [
                'code' => 'ESENTE',
                'description' => 'Operazioni esenti',
                'rate' => 0,
                'nature' => 'N4',
                'scope' => CodiceIva::SCOPE_BOTH,
                'special_rule' => CodiceIva::SPECIAL_RULE_ORDINARY,
                'conto_vendite_id' => $accounts['0400200002']->id,
                'conto_acquisti_id' => $accounts['0300200001']->id,
                'detraibilita_percent' => 0,
            ],
            [
                'code' => 'NIMP',
                'description' => 'Operazioni non imponibili',
                'rate' => 0,
                'nature' => 'N3.5',
                'scope' => CodiceIva::SCOPE_SALE,
                'special_rule' => CodiceIva::SPECIAL_RULE_ORDINARY,
                'conto_vendite_id' => $accounts['0400200002']->id,
                'detraibilita_percent' => 100,
            ],
            [
                'code' => 'RC',
                'description' => 'Reverse charge acquisti',
                'rate' => 0,
                'nature' => 'N6',
                'scope' => CodiceIva::SCOPE_PURCHASE,
                'special_rule' => CodiceIva::SPECIAL_RULE_REVERSE_CHARGE,
                'conto_acquisti_id' => $accounts['0300100001']->id,
                'conto_iva_credito_id' => $accounts['0100300001']->id,
                'conto_iva_debito_id' => $accounts['0200200001']->id,
                'detraibilita_percent' => 100,
            ],
            [
                'code' => 'SPLIT22',
                'description' => 'Vendite split payment 22%',
                'rate' => 22,
                'nature' => null,
                'scope' => CodiceIva::SCOPE_SALE,
                'special_rule' => CodiceIva::SPECIAL_RULE_SPLIT_PAYMENT,
                'conto_vendite_id' => $accounts['0400100001']->id,
                'conto_iva_debito_id' => $accounts['0200200001']->id,
                'detraibilita_percent' => 100,
            ],
        ];

        foreach ($definitions as $definition) {
            CodiceIva::query()->updateOrCreate(
                ['code' => $definition['code']],
                array_merge($definition, ['is_active' => true])
            );
        }
    }
}
