<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\SoftDeletes;

class Subject extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    protected $table = 'subjects';

    protected $fillable = [
        'tenant_id',
        'customer_code',
        'company_name',
        'vat_number',
        'tax_code',
        'pec',
        'sdi_code',
        'customer_type',
        'status',
        'is_third_party_principal',
        'payment_terms',
        'payment_method_id',
        'credit_limit',
        'currency_code',
        'address',
        'email',
        'phone',
        'dichiarazione_intento_protocollo',
        'dichiarazione_intento_data',
        'notes',
        'created_by',
        'is_customer',
        'is_supplier',
    ];

    protected $casts = [
        'is_customer' => 'boolean',
        'is_supplier' => 'boolean',
        'is_third_party_principal' => 'boolean',
        'dichiarazione_intento_data' => 'date',
    ];

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class, 'customer_id', 'id');
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class, 'customer_id', 'id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }
}
