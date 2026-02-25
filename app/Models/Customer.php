<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modello per la gestione dei clienti.
 *
 * @package App\Models
 */
class Customer extends Subject
{
    protected $primaryKey = 'id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected static function booted(): void
    {
        static::addGlobalScope('customer_role', function ($query) {
            $query->where('is_customer', true);
        });

        static::creating(function (self $model) {
            $model->is_customer = true;
        });
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class, 'customer_id', 'id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class, 'customer_id', 'id');
    }

    public function customerSubscriptions(): HasMany
    {
        return $this->hasMany(CustomerSubscription::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function thirdPartyPriceLists(): HasMany
    {
        return $this->hasMany(ThirdPartyPriceList::class, 'principal_customer_id');
    }

    public function inboundDdts(): HasMany
    {
        return $this->hasMany(InboundDdt::class, 'principal_customer_id');
    }
}
