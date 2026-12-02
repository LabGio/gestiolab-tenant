<?php

namespace Database\Factories;

use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\CompanySetting>
 */
class CompanySettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $legalForms = ['SRL', 'SPA', 'SNC', 'SAS', 'SS', 'Ditta Individuale'];
        $taxRegimes = ['RF01', 'RF02', 'RF19']; // Ordinario, Contribuenti minimi, Forfettario

        return [
            'tenant_id' => app(TenantContext::class)->current()->getKey(),
            'company_name' => fake()->company(),
            'vat_number' => 'IT' . fake()->numerify('###########'),
            'tax_code' => fake()->numerify('###########'),
            'legal_form' => fake()->randomElement($legalForms),
            'phone' => fake()->phoneNumber(),
            'mobile' => fake()->phoneNumber(),
            'email' => fake()->companyEmail(),
            'website' => fake()->url(),
            'pec' => fake()->userName() . '@pec.it',
            'sdi_code' => strtoupper(fake()->bothify('???????')),
            'rea_number' => fake()->numerify('######'),
            'rea_office' => fake()->randomElement(['MI', 'RM', 'TO', 'NA', 'FI']),
            'share_capital' => fake()->randomFloat(2, 10000, 500000),
            'share_capital_status' => fake()->randomElement(['fully_paid', 'partially_paid']),
            'in_liquidation' => false,
            'tax_regime' => fake()->randomElement($taxRegimes),
            'bank_name' => fake()->randomElement(['Intesa Sanpaolo', 'UniCredit', 'Banco BPM', 'BPER Banca']),
            'iban' => 'IT' . fake()->numerify('##') . fake()->bothify('?') . fake()->numerify('####################'),
            'swift_bic' => strtoupper(fake()->bothify('????????###')),
            'logo_path' => null,
            'invoice_footer' => 'Pagamento a ' . fake()->randomElement(['30', '60', '90']) . ' giorni data fattura',
            'quote_footer' => 'Offerta valida ' . fake()->randomElement(['30', '60', '90']) . ' giorni',
            'payment_terms' => 'Pagamento: bonifico bancario',
            'notes' => fake()->optional()->sentence(),
            'is_active' => true,
        ];
    }
}
