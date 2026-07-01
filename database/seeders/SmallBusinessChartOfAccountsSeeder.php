<?php

namespace Database\Seeders;

use App\Models\CodiceIva;
use App\Models\CompanySetting;
use App\Models\Conto;
use App\Models\PianoDeiConti;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SmallBusinessChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $company = CompanySetting::active();
        $piano = PianoDeiConti::defaultFor($company);

        DB::transaction(function () use ($piano): void {
            CodiceIva::query()->delete();
            Conto::query()->where('piano_dei_conti_id', $piano->id)->delete();

            $accounts = $this->seedAccounts($piano);

            $vatSeeder = new \Database\Seeders\BaseAccountingVatCodesSeeder();
            $vatSeeder->seedFor($piano, $accounts);

            $this->assignDefaultVatCodes($accounts);
        });
    }

    /**
     * @return array<string, Conto>
     */
    private function seedAccounts(PianoDeiConti $piano): array
    {
        $definitions = [
            ['code' => '01', 'parent_code' => null, 'name' => 'ATTIVO', 'description' => 'Mastro attivo', 'type' => 'asset', 'level' => 1, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '01001', 'parent_code' => '01', 'name' => 'Liquidità', 'description' => 'Disponibilità liquide', 'type' => 'asset', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0100100001', 'parent_code' => '01001', 'name' => 'Banca c/c', 'description' => 'Conto corrente bancario principale', 'type' => 'asset', 'level' => 3, 'is_postable' => true, 'system_key' => 'bank', 'deducibilita_percentuale' => 0],
            ['code' => '0100100002', 'parent_code' => '01001', 'name' => 'Cassa', 'description' => 'Denaro contante in sede', 'type' => 'asset', 'level' => 3, 'is_postable' => true, 'system_key' => 'cash', 'deducibilita_percentuale' => 0],
            ['code' => '01002', 'parent_code' => '01', 'name' => 'Crediti commerciali', 'description' => 'Crediti verso clienti', 'type' => 'asset', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0100200001', 'parent_code' => '01002', 'name' => 'Crediti v/clienti Italia', 'description' => 'Crediti verso clienti italiani', 'type' => 'asset', 'level' => 3, 'is_postable' => true, 'system_key' => 'customer_receivable', 'deducibilita_percentuale' => 0],
            ['code' => '0100200002', 'parent_code' => '01002', 'name' => 'Crediti v/clienti UE', 'description' => 'Crediti verso clienti esteri UE', 'type' => 'asset', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 0],
            ['code' => '01003', 'parent_code' => '01', 'name' => 'Crediti IVA e imposte', 'description' => 'Crediti IVA e fiscali', 'type' => 'asset', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0100300001', 'parent_code' => '01003', 'name' => 'IVA a credito', 'description' => 'IVA a credito da acquisti', 'type' => 'asset', 'level' => 3, 'is_postable' => true, 'system_key' => 'vat_credit', 'deducibilita_percentuale' => 0],
            ['code' => '0100300002', 'parent_code' => '01003', 'name' => 'IVA split payment da stornare', 'description' => 'IVA split payment da recuperare', 'type' => 'asset', 'level' => 3, 'is_postable' => true, 'system_key' => 'split_payment_vat', 'deducibilita_percentuale' => 0],

            ['code' => '02', 'parent_code' => null, 'name' => 'PASSIVO', 'description' => 'Mastro passivo', 'type' => 'liability', 'level' => 1, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '02001', 'parent_code' => '02', 'name' => 'Debiti commerciali', 'description' => 'Debiti verso fornitori', 'type' => 'liability', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0200100001', 'parent_code' => '02001', 'name' => 'Debiti v/fornitori', 'description' => 'Fornitori nazionali', 'type' => 'liability', 'level' => 3, 'is_postable' => true, 'system_key' => 'supplier_payable', 'deducibilita_percentuale' => 0],
            ['code' => '0200100002', 'parent_code' => '02001', 'name' => 'Debiti v/fornitori UE', 'description' => 'Fornitori comunitari', 'type' => 'liability', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 0],
            ['code' => '02002', 'parent_code' => '02', 'name' => 'Debiti tributari', 'description' => 'Debiti fiscali e verso erario', 'type' => 'liability', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0200200001', 'parent_code' => '02002', 'name' => 'IVA a debito', 'description' => 'IVA a debito da vendite', 'type' => 'liability', 'level' => 3, 'is_postable' => true, 'system_key' => 'vat_debit', 'deducibilita_percentuale' => 0],
            ['code' => '0200200002', 'parent_code' => '02002', 'name' => 'Erario c/ritenute', 'description' => 'Debiti per ritenute e imposte', 'type' => 'liability', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 0],

            ['code' => '03', 'parent_code' => null, 'name' => 'COSTI', 'description' => 'Mastro costi', 'type' => 'expense', 'level' => 1, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '03001', 'parent_code' => '03', 'name' => 'Acquisti e materie', 'description' => 'Acquisti merci e materiali', 'type' => 'expense', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0300100001', 'parent_code' => '03001', 'name' => 'Acquisto merci Italia', 'description' => 'Acquisti merci con IVA ordinaria', 'type' => 'expense', 'level' => 3, 'is_postable' => true, 'system_key' => 'purchases_expense', 'deducibilita_percentuale' => 100],
            ['code' => '0300100002', 'parent_code' => '03001', 'name' => 'Acquisto merci agevolate', 'description' => 'Acquisti con IVA agevolata', 'type' => 'expense', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 100],
            ['code' => '03002', 'parent_code' => '03', 'name' => 'Servizi generali', 'description' => 'Servizi operativi e professionali', 'type' => 'expense', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0300200001', 'parent_code' => '03002', 'name' => 'Consulenze professionali', 'description' => 'Consulenze e prestazioni professionali', 'type' => 'expense', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 100],
            ['code' => '0300200002', 'parent_code' => '03002', 'name' => 'Telefonia e connettività', 'description' => 'Spese telefoniche e internet', 'type' => 'expense', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 80],
            ['code' => '03003', 'parent_code' => '03', 'name' => 'Trasporti e automezzi', 'description' => 'Costi auto e mobilità', 'type' => 'expense', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0300300001', 'parent_code' => '03003', 'name' => 'Spese carburante', 'description' => 'Carburante e rifornimenti', 'type' => 'expense', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 50],
            ['code' => '0300300002', 'parent_code' => '03003', 'name' => 'Manutenzione automezzi', 'description' => 'Riparazioni e manutenzione mezzi', 'type' => 'expense', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 20],

            ['code' => '04', 'parent_code' => null, 'name' => 'RICAVI', 'description' => 'Mastro ricavi', 'type' => 'revenue', 'level' => 1, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '04001', 'parent_code' => '04', 'name' => 'Vendite Italia', 'description' => 'Ricavi da mercato italiano', 'type' => 'revenue', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0400100001', 'parent_code' => '04001', 'name' => 'Vendite prodotti 22%', 'description' => 'Ricavi da vendita prodotti imponibili 22%', 'type' => 'revenue', 'level' => 3, 'is_postable' => true, 'system_key' => 'sales_revenue', 'deducibilita_percentuale' => 0],
            ['code' => '0400100002', 'parent_code' => '04001', 'name' => 'Vendite servizi 22%', 'description' => 'Ricavi da servizi imponibili 22%', 'type' => 'revenue', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 0],
            ['code' => '04002', 'parent_code' => '04', 'name' => 'Vendite agevolate ed estero', 'description' => 'Vendite agevolate, UE e non imponibili', 'type' => 'revenue', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0400200001', 'parent_code' => '04002', 'name' => 'Vendite prodotti 10%', 'description' => 'Ricavi da vendita con IVA 10%', 'type' => 'revenue', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 0],
            ['code' => '0400200002', 'parent_code' => '04002', 'name' => 'Vendite non imponibili', 'description' => 'Ricavi non imponibili o esenti', 'type' => 'revenue', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 0],

            ['code' => '05', 'parent_code' => null, 'name' => 'PATRIMONIO NETTO', 'description' => 'Mastro patrimonio netto', 'type' => 'equity', 'level' => 1, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '05001', 'parent_code' => '05', 'name' => 'Capitale e riserve', 'description' => 'Capitale sociale e riserve', 'type' => 'equity', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0500100001', 'parent_code' => '05001', 'name' => 'Capitale sociale', 'description' => 'Capitale sottoscritto', 'type' => 'equity', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 0],
            ['code' => '0500100002', 'parent_code' => '05001', 'name' => 'Riserva utili', 'description' => 'Riserva da utili accantonati', 'type' => 'equity', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 0],
            ['code' => '05002', 'parent_code' => '05', 'name' => 'Risultato esercizio', 'description' => 'Utile o perdita d’esercizio', 'type' => 'equity', 'level' => 2, 'is_postable' => false, 'deducibilita_percentuale' => 0],
            ['code' => '0500200001', 'parent_code' => '05002', 'name' => 'Utile d’esercizio', 'description' => 'Utile d’esercizio da destinare', 'type' => 'equity', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 0],
            ['code' => '0500200002', 'parent_code' => '05002', 'name' => 'Perdita d’esercizio', 'description' => 'Perdita d’esercizio da coprire', 'type' => 'equity', 'level' => 3, 'is_postable' => true, 'deducibilita_percentuale' => 0],
        ];

        $created = [];

        foreach ($definitions as $definition) {
            $parent = $definition['parent_code'] ? ($created[$definition['parent_code']] ?? null) : null;

            $payload = [
                'piano_dei_conti_id' => $piano->id,
                'parent_id' => $parent?->id,
                'code' => $definition['code'],
                'name' => $definition['name'],
                'description' => $definition['description'],
                'type' => $definition['type'],
                'level' => $definition['level'],
                'deducibilita_percentuale' => $definition['deducibilita_percentuale'],
                'is_postable' => $definition['is_postable'],
                'is_active' => true,
            ];

            if (!empty($definition['system_key'])) {
                $payload['system_key'] = $definition['system_key'];
            }

            $account = Conto::query()->create($payload);
            $created[$definition['code']] = $account;
        }

        return $created;
    }

    /**
     * @param array<string, Conto> $accounts
     */
    private function assignDefaultVatCodes(array $accounts): void
    {
        $defaultVatMap = [
            '0300100001' => 'IVA22A',
            '0300100002' => 'IVA10A',
            '0300200001' => 'IVA22A',
            '0300200002' => 'IVA22A',
            '0300300001' => 'IVA22A50',
            '0400100001' => 'IVA22V',
            '0400100002' => 'IVA22V',
            '0400200001' => 'IVA10V',
            '0400200002' => 'NIMP',
        ];

        $vatCodes = CodiceIva::query()->get()->keyBy('code');

        foreach ($defaultVatMap as $accountCode => $vatCode) {
            $account = $accounts[$accountCode] ?? null;
            $vat = $vatCodes->get($vatCode);

            if (!$account || !$vat) {
                continue;
            }

            $account->default_codice_iva_id = $vat->id;
            $account->save();
        }
    }
}
