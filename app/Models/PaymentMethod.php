<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMethod extends Model
{
    use HasFactory, BelongsToTenant;

    public const METHOD_TYPES = [
        'RIMESSA_DIRETTA' => 'Rimessa diretta',
        'BONIFICO' => 'Bonifico',
        'ASSEGNO' => 'Assegno',
        'RIBA' => 'Ri.Ba.',
    ];

    public const INSTALLMENT_PLANS = [
        '30' => '30',
        '30/60' => '30/60',
        '30/60/90' => '30/60/90',
        '30/60/90/120' => '30/60/90/120',
        '60' => '60',
        '60/90' => '60/90',
        '60/90/120' => '60/90/120',
        '90' => '90',
        '90/120' => '90/120',
        '120' => '120',
    ];

    public const DUE_REFERENCES = [
        'FM' => 'FM',
        'DT' => 'DT',
    ];

    public const ADDITIONAL_DAYS = [5, 10, 15, 20, 25];

    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'method_type',
        'installment_plan',
        'due_reference',
        'additional_days',
        'is_active',
    ];

    protected $casts = [
        'additional_days' => 'integer',
        'is_active' => 'boolean',
    ];

    public function subjects(): HasMany
    {
        return $this->hasMany(Subject::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public static function buildName(array $attributes): string
    {
        $methodType = strtoupper(trim((string) ($attributes['method_type'] ?? '')));
        $installmentPlan = trim((string) ($attributes['installment_plan'] ?? ''));
        $dueReference = strtoupper(trim((string) ($attributes['due_reference'] ?? '')));
        $additionalDays = isset($attributes['additional_days']) && $attributes['additional_days'] !== ''
            ? (int) $attributes['additional_days']
            : null;

        $parts = [static::METHOD_TYPES[$methodType] ?? $methodType];

        if ($installmentPlan !== '') {
            $parts[] = $installmentPlan . ' GG';
        }

        if ($dueReference !== '') {
            $parts[] = $dueReference;
        }

        $name = trim(implode(' ', array_filter($parts)));

        if (!is_null($additionalDays) && $additionalDays > 0) {
            $name .= ' + ' . $additionalDays;
        }

        return $name;
    }

    public static function buildCode(array $attributes): string
    {
        $parts = [
            strtolower(trim((string) ($attributes['method_type'] ?? ''))),
            strtolower(str_replace('/', '-', trim((string) ($attributes['installment_plan'] ?? 'none')))),
            strtolower(trim((string) ($attributes['due_reference'] ?? 'none'))),
            (string) (isset($attributes['additional_days']) && $attributes['additional_days'] !== '' ? (int) $attributes['additional_days'] : 0),
        ];

        return implode('_', $parts);
    }

    public function getMethodTypeLabelAttribute(): string
    {
        return static::METHOD_TYPES[$this->method_type] ?? (string) $this->method_type;
    }
}
