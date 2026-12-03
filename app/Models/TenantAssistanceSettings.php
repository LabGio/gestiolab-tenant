<?php

namespace App\Models;

use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class TenantAssistanceSettings extends Model
{
    public const DEFAULTS = [
        'callout_fee' => 40,
        'callout_included_minutes' => 30,
        'hourly_rate' => 40,
        'expiring_days_threshold' => 14,
        'remaining_minutes_low_threshold' => 60,
    ];

    public const LABELS = [
        'callout_fee' => 'Diritto di chiamata (€)',
        'callout_included_minutes' => 'Minuti inclusi nella chiamata',
        'hourly_rate' => 'Tariffa oraria (€)',
        'expiring_days_threshold' => 'Giorni di anticipo avviso scadenza',
        'remaining_minutes_low_threshold' => 'Soglia minuti residui',
    ];

    protected $table = 'tenant_assistance_settings';
    protected $primaryKey = 'tenant_id';
    public $incrementing = false;
    protected $fillable = ['callout_fee', 'callout_included_minutes', 'hourly_rate', 'expiring_days_threshold', 'remaining_minutes_low_threshold'];

    public static function rules(): array
    {
        return [
            'callout_fee' => 'required|numeric|min:0|max:99999999.99|decimal:0,2',
            'callout_included_minutes' => 'required|integer|min:0|max:4294967295',
            'hourly_rate' => 'required|numeric|min:0|max:99999999.99|decimal:0,2',
            'expiring_days_threshold' => 'required|integer|min:0|max:36500',
            'remaining_minutes_low_threshold' => 'required|integer|min:0|max:4294967295',
        ];
    }

    public static function current(): self
    {
        $tenantId = app(TenantContext::class)->current()->getKey();

        return static::query()->find($tenantId)
            ?? throw new LogicException('Impostazioni assistenza aziendali non configurate.');
    }
}
