<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InboundDdt extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'document_number',
        'document_date',
        'principal_customer_id',
        'status',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'document_date' => 'date',
    ];

    public function principalCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'principal_customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InboundDdtItem::class);
    }

    public function outboundDdts(): HasMany
    {
        return $this->hasMany(Ddt::class, 'inbound_ddt_id');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }
}
