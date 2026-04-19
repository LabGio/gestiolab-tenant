<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CompanySetting extends Model
{
    use HasFactory;

    public const REGIME_SEMPLIFICATA = 'semplificata';
    public const REGIME_ORDINARIA = 'ordinaria';

    public const TAX_REGIME_OPTIONS = [
        'RF01' => ['label' => 'Regime ordinario', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF02' => ['label' => 'Regime dei contribuenti minimi', 'accounting_view' => self::REGIME_SEMPLIFICATA],
        'RF04' => ['label' => 'Agricoltura e attivita connesse e pesca', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF05' => ['label' => 'Vendita sali e tabacchi', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF06' => ['label' => 'Commercio fiammiferi', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF07' => ['label' => 'Editoria', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF08' => ['label' => 'Gestione servizi di telefonia pubblica', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF09' => ['label' => 'Rivendita documenti di trasporto pubblico e sosta', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF10' => ['label' => 'Intrattenimenti, giochi e altre attivita', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF11' => ['label' => 'Agenzie viaggi e turismo', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF12' => ['label' => 'Agriturismo', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF13' => ['label' => 'Vendite a domicilio', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF14' => ['label' => 'Rivendita beni usati, arte, antiquariato o collezione', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF15' => ['label' => 'Agenzie di vendite all asta di arte, antiquariato o collezione', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF16' => ['label' => 'IVA per cassa P.A.', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF17' => ['label' => 'IVA per cassa', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF18' => ['label' => 'Altro', 'accounting_view' => self::REGIME_ORDINARIA],
        'RF19' => ['label' => 'Regime forfettario', 'accounting_view' => self::REGIME_SEMPLIFICATA],
    ];

    protected $fillable = [
        'company_name',
        'vat_number',
        'tax_code',
        'legal_form',
        'phone',
        'mobile',
        'email',
        'website',
        'pec',
        'sdi_code',
        'rea_number',
        'rea_office',
        'share_capital',
        'share_capital_status',
        'in_liquidation',
        'tax_regime',
        'bank_name',
        'iban',
        'swift_bic',
        'logo_path',
        'invoice_footer',
        'quote_footer',
        'payment_terms',
        'notes',
        'regime_contabile',
        'is_active',
    ];

    protected $casts = [
        'share_capital' => 'decimal:2',
        'in_liquidation' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function getRegimeContabileAttribute($value): string
    {
        // Fallback sicuro: se il DB non ha ancora il valore, usa default da config.
        $value = is_string($value) && $value !== '' ? $value : null;
        $default = (string) config('accounting.default_regime', self::REGIME_SEMPLIFICATA);
        return $value ?: $default;
    }

    public function usesSimplifiedAccountingView(): bool
    {
        return $this->regime_contabile === self::REGIME_SEMPLIFICATA;
    }

    public static function taxRegimeOptions(): array
    {
        return self::TAX_REGIME_OPTIONS;
    }

    /**
     * Get all addresses for this company.
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(CompanyAddress::class);
    }

    /**
     * Get the default address.
     */
    public function defaultAddress()
    {
        return $this->addresses()->where('is_default', true)->first();
    }

    /**
     * Get addresses by type.
     */
    public function addressesByType(string $type)
    {
        return $this->addresses()->where('type', $type)->get();
    }

    /**
     * Get the legal address.
     */
    public function legalAddress()
    {
        return $this->addresses()->where('type', 'legal')->first();
    }

    /**
     * Get the operational address.
     */
    public function operationalAddress()
    {
        return $this->addresses()->where('type', 'operational')->first();
    }

    /**
     * Get the active company settings (should be only one).
     */
    public static function active()
    {
        return self::where('is_active', true)->first();
    }

    /**
     * Get formatted company name with legal form.
     */
    public function getFullNameAttribute(): string
    {
        return $this->legal_form
            ? "{$this->company_name} {$this->legal_form}"
            : $this->company_name;
    }

    /**
     * Get formatted tax info.
     */
    public function getTaxInfoAttribute(): string
    {
        $info = [];

        if ($this->vat_number) {
            $info[] = "P.IVA: {$this->vat_number}";
        }

        if ($this->tax_code) {
            $info[] = "C.F.: {$this->tax_code}";
        }

        return implode(' - ', $info);
    }

    /**
     * Get formatted REA info.
     */
    public function getReaInfoAttribute(): ?string
    {
        if ($this->rea_number && $this->rea_office) {
            return "REA {$this->rea_office} n. {$this->rea_number}";
        }

        return null;
    }
}
