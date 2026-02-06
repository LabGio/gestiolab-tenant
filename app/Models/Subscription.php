<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    protected $fillable = [
        'name',
        'monthly_hours',
        'price',
        'hourly_rate',
        'duration_months',
        'is_active',
    ];

    public function customerSubscriptions()
    {
        return $this->hasMany(CustomerSubscription::class);
    }
}
