<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    use HasFactory, BelongsToTenant;

    public const TYPE_HOURLY = 'hourly';
    public const TYPE_FLAT_RATE = 'flat_rate';

    protected $fillable = [
        'tenant_id',
        'name',
        'type',
        'monthly_hours',
        'price',
        'hourly_rate',
        'duration_months',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'hourly_rate' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public static function typeOptions(): array
    {
        return [
            self::TYPE_HOURLY => 'A scalare',
            self::TYPE_FLAT_RATE => 'Forfettario',
        ];
    }

    public function isHourly(): bool
    {
        return ($this->type ?? self::TYPE_HOURLY) === self::TYPE_HOURLY;
    }

    public function isFlatRate(): bool
    {
        return ($this->type ?? self::TYPE_HOURLY) === self::TYPE_FLAT_RATE;
    }

    public function getTypeLabelAttribute(): string
    {
        return self::typeOptions()[$this->type ?? self::TYPE_HOURLY] ?? ($this->type ?? self::TYPE_HOURLY);
    }

    public function customerSubscriptions()
    {
        return $this->hasMany(CustomerSubscription::class);
    }
}
