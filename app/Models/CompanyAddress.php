<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyAddress extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'company_setting_id',
        'type',
        'label',
        'address',
        'address_line_2',
        'city',
        'province',
        'postal_code',
        'country',
        'phone',
        'email',
        'is_default',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function companySetting(): BelongsTo
    {
        return $this->belongsTo(CompanySetting::class);
    }

    /**
     * Set this address as default.
     */
    public function setAsDefault(): void
    {
        $tenantId = app(TenantContext::class)->current()->getKey();

        if ($this->tenant_id !== null && (int) $this->tenant_id !== (int) $tenantId) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Indirizzo fuori dal contesto aziendale.');
        }

        self::where('tenant_id', $tenantId)
            ->where('company_setting_id', $this->company_setting_id)
            ->update(['is_default' => false]);

        $this->is_default = true;
        $this->save();
    }

    /**
     * Get formatted full address.
     */
    public function getFullAddressAttribute(): string
    {
        $parts = [$this->address];

        if ($this->address_line_2) {
            $parts[] = $this->address_line_2;
        }

        $cityLine = $this->postal_code . ' ' . $this->city;
        if ($this->province) {
            $cityLine .= ' (' . strtoupper($this->province) . ')';
        }
        $parts[] = $cityLine;

        if ($this->country && $this->country !== 'IT') {
            $parts[] = strtoupper($this->country);
        }

        return implode("\n", $parts);
    }

    /**
     * Get formatted single line address.
     */
    public function getSingleLineAddressAttribute(): string
    {
        $parts = [$this->address];

        if ($this->address_line_2) {
            $parts[] = $this->address_line_2;
        }

        $parts[] = $this->postal_code;
        $parts[] = $this->city;

        if ($this->province) {
            $parts[] = '(' . strtoupper($this->province) . ')';
        }

        if ($this->country && $this->country !== 'IT') {
            $parts[] = strtoupper($this->country);
        }

        return implode(', ', $parts);
    }

    /**
     * Get address type label.
     */
    public function getTypeLabelAttribute(): string
    {
        $labels = [
            'legal' => 'Sede Legale',
            'operational' => 'Sede Operativa',
            'warehouse' => 'Magazzino',
            'administrative' => 'Sede Amministrativa',
            'billing' => 'Fatturazione',
            'shipping' => 'Spedizione',
            'other' => 'Altro',
        ];

        return $labels[$this->type] ?? $this->type;
    }

    /**
     * Get display name for this address.
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->label ?: $this->type_label;
    }
}
