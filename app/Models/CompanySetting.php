<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use App\Services\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class CompanySetting extends Model
{
    use HasFactory, BelongsToTenant;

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
        'tenant_id',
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
        $context = app(TenantContext::class);

        try {
            $tenantId = $context->current()->getKey();
        } catch (LogicException) {
            throw new AuthorizationException('Contesto aziendale obbligatorio.');
        }

        return self::query()
            ->where('tenant_id', $tenantId)
            ->where('is_active', true)
            ->first();
    }

    public static function activeOrFirst(): ?self
    {
        $active = self::active();
        if ($active) {
            return $active;
        }

        return self::query()
            ->where('tenant_id', app(TenantContext::class)->current()->getKey())
            ->first();
    }

    /**
     * Get formatted company name.
     */
    public function getFullNameAttribute(): string
    {
        return $this->company_name;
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
