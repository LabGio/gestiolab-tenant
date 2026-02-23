<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Modello per la gestione dei clienti.
 *
 * @package App\Models
 */
class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $primaryKey = 'id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = [
        'customer_code',
        'company_name',
        'vat_number',
        'tax_code',
        'customer_type',
        'status',
        'is_third_party_principal',
        'payment_terms',
        'credit_limit',
        'currency_code',
        'email',
        'phone',
        'notes',
        'created_by',
    ];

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
