<?php

namespace Database\Seeders;

use App\Models\CompanySetting;
use App\Services\TenantContext;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CompanySettingSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $tenantId = app(TenantContext::class)->current()->getKey();
        // Ensure only one active company
        CompanySetting::query()->where('tenant_id', $tenantId)->update(['is_active' => false]);

        // Upsert company settings
        $company = CompanySetting::updateOrCreate([
            'tenant_id' => $tenantId,
            'company_name' => 'GestioLab',
        ], [
            'company_name' => 'GestioLab',
            'vat_number' => 'IT12345678901',
            'tax_code' => '12345678901',
            'legal_form' => 'SRL',
            'phone' => '+39 02 1234567',
            'mobile' => '+39 333 1234567',
            'email' => 'info@gestiolab.it',
            'website' => 'https://www.gestiolab.it',
            'pec' => 'gestiolab@pec.it',
            'sdi_code' => 'ABCDEFG',
            'rea_number' => '123456',
            'rea_office' => 'MI',
            'share_capital' => 10000.00,
            'share_capital_status' => 'fully_paid',
            'in_liquidation' => false,
            'tax_regime' => 'RF01',
            'bank_name' => 'Intesa Sanpaolo',
            'iban' => 'IT60X0542811101000000123456',
            'swift_bic' => 'BCITITMM',
            'invoice_footer' => 'Pagamento a 30 giorni data fattura. Interessi di mora ai sensi del D.Lgs 231/2002.',
            'quote_footer' => 'Offerta valida 30 giorni. Prezzi IVA esclusa.',
            'payment_terms' => 'Pagamento: bonifico bancario entro 30 giorni dalla data fattura',
            'notes' => 'Società con socio unico',
            'is_active' => true,
        ]);

        // Upsert legal address (sede legale)
        $company->addresses()->updateOrCreate([
            'type' => 'legal',
            'label' => 'Sede Legale',
        ], [
            'tenant_id' => $tenantId,
            'address' => 'Via Roma, 123',
            'city' => 'Milano',
            'province' => 'MI',
            'postal_code' => '20121',
            'country' => 'IT',
            'phone' => '+39 02 1234567',
            'email' => 'info@gestiolab.it',
            'is_default' => true,
            'is_active' => true,
        ]);

        // Upsert operational address (sede operativa)
        $company->addresses()->updateOrCreate([
            'type' => 'operational',
            'label' => 'Sede Operativa Milano',
        ], [
            'tenant_id' => $tenantId,
            'address' => 'Via Giuseppe Verdi, 45',
            'address_line_2' => 'Scala B, Piano 3',
            'city' => 'Milano',
            'province' => 'MI',
            'postal_code' => '20122',
            'country' => 'IT',
            'phone' => '+39 02 7654321',
            'email' => 'operativo@gestiolab.it',
            'is_default' => false,
            'is_active' => true,
        ]);

        // Upsert warehouse address (magazzino)
        $company->addresses()->updateOrCreate([
            'type' => 'warehouse',
            'label' => 'Magazzino Centrale',
        ], [
            'tenant_id' => $tenantId,
            'address' => 'Via dell\'Industria, 67',
            'city' => 'Sesto San Giovanni',
            'province' => 'MI',
            'postal_code' => '20099',
            'country' => 'IT',
            'phone' => '+39 02 9876543',
            'email' => 'magazzino@gestiolab.it',
            'is_default' => false,
            'is_active' => true,
            'notes' => 'Orario carico/scarico: Lun-Ven 8:00-18:00',
        ]);

        // Upsert administrative address (sede amministrativa)
        $company->addresses()->updateOrCreate([
            'type' => 'administrative',
            'label' => 'Sede Amministrativa',
        ], [
            'tenant_id' => $tenantId,
            'address' => 'Viale Europa, 10',
            'address_line_2' => 'Interno 5',
            'city' => 'Milano',
            'province' => 'MI',
            'postal_code' => '20100',
            'country' => 'IT',
            'phone' => '+39 02 2222333',
            'email' => 'amministrazione@gestiolab.it',
            'is_default' => false,
            'is_active' => true,
        ]);
    }
}

