<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ThirdPartyPriceList extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'principal_customer_id',
        'product_id',
        'processing_type_id',
        'processing_type',
        'unit_price',
        'currency',
        'valid_from',
        'valid_to',
        'notes',
    ];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'valid_from' => 'date',
        'valid_to' => 'date',
    ];

    public function principalCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'principal_customer_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function processingType(): BelongsTo
    {
        return $this->belongsTo(ProcessingType::class);
    }
}
