<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;

class CustomerSubscription extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'subscription_id',
        'start_date',
        'end_date',
        'monthly_hours',
        'remaining_minutes',
        'deferred_minutes',
        'negative_minutes_limit',
        'extra_billing_mode',
        'expiration_policy',
        'status',
        'notified_expiring_at',
        'notified_depleted_at',
        'notified_low_remaining_at',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date'   => 'date',
        'notified_expiring_at' => 'datetime',
        'notified_depleted_at' => 'datetime',
        'notified_low_remaining_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function tickets()
    {
        return $this->hasMany(Ticket::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function tracksHours(): bool
    {
        return ($this->subscription?->type ?? Subscription::TYPE_HOURLY) === Subscription::TYPE_HOURLY;
    }

    public function isFlatRate(): bool
    {
        return !$this->tracksHours();
    }

    public function hasEnoughMinutes(int $minutes): bool
    {
        if ($this->isFlatRate()) {
            return true;
        }

        return $this->remaining_minutes >= $minutes;
    }
}
