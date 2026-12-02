<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Address extends Model
{
    use HasFactory, BelongsToTenant;

    public const TYPE_BILLING = 'BILLING';
    public const TYPE_SHIPPING = 'SHIPPING';
    public const TYPE_LEGAL = 'LEGAL';
    public const TYPE_OPERATIVE = 'OPERATIVE';

    protected $primaryKey = 'address_id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = [
        'tenant_id',
        'subject_id',
        'customer_id',
        'address_type',
        'is_default',
        'recipient_name',
        'street',
        'street_number',
        'additional_info',
        'zip_code',
        'city',
        'province',
        'country_code',
        'is_foreign_address',
        'notes',
    ];

    public static function allowedAddressTypes(): array
    {
        return [
            self::TYPE_BILLING,
            self::TYPE_SHIPPING,
            self::TYPE_LEGAL,
            self::TYPE_OPERATIVE,
        ];
    }

    public static function addressTypeLabels(): array
    {
        return [
            self::TYPE_BILLING => 'Fatturazione',
            self::TYPE_SHIPPING => 'Spedizione',
            self::TYPE_LEGAL => 'Legale',
            self::TYPE_OPERATIVE => 'Operativa',
        ];
    }

    public function scopeOfType($query, string $type)
    {
        $type = strtoupper(trim($type));

        return $query->where(function ($inner) use ($type) {
            $inner->where('address_type', $type)
                ->orWhere('address_type', 'like', $type . ',%')
                ->orWhere('address_type', 'like', '%,' . $type . ',%')
                ->orWhere('address_type', 'like', '%,' . $type);
        });
    }

    public function getAddressTypesAttribute(): array
    {
        $raw = (string) ($this->attributes['address_type'] ?? '');

        if ($raw === '') {
            return [];
        }

        return collect(explode(',', $raw))
            ->map(fn ($type) => strtoupper(trim((string) $type)))
            ->filter(fn ($type) => in_array($type, self::allowedAddressTypes(), true))
            ->unique()
            ->values()
            ->all();
    }

    public function getAddressTypeLabelsAttribute(): array
    {
        $labels = self::addressTypeLabels();

        return collect($this->address_types)
            ->map(fn ($type) => $labels[$type] ?? $type)
            ->values()
            ->all();
    }

    public function setAddressTypeAttribute($value): void
    {
        $types = is_array($value) ? $value : explode(',', (string) $value);

        $normalized = collect($types)
            ->map(fn ($type) => strtoupper(trim((string) $type)))
            ->filter(fn ($type) => in_array($type, self::allowedAddressTypes(), true))
            ->unique()
            ->values()
            ->all();

        $this->attributes['address_type'] = implode(',', $normalized);
    }

    public function setAddressTypesAttribute($value): void
    {
        $this->setAddressTypeAttribute($value);
    }

    public function hasAddressType(string $type): bool
    {
        return in_array(strtoupper(trim($type)), $this->address_types, true);
    }

    public function getSubjectIdAttribute(): ?int
    {
        return isset($this->attributes['customer_id']) ? (int) $this->attributes['customer_id'] : null;
    }

    public function setSubjectIdAttribute($value): void
    {
        $this->attributes['customer_id'] = $value;
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'customer_id', 'id');
    }

    public function customer(): BelongsTo
    {
        return $this->subject();
    }
}
