<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class DdtItem extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'ddt_id',
        'order_item_id',
        'invoice_item_id',
        'product_id',
        'nameproduct',
        'description',
        'sku',
        'barcode',
        'quantity',
        'price',
        'vat_rate',
        'nature_id',
        'subtotal',
        'processing_type',
        'processing_type_id',
        'third_party_price_list_id',
        'price_manually_overridden',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'nature_id' => 'integer',
        'price_manually_overridden' => 'boolean',
    ];

    public function ddt(): BelongsTo
    {
        return $this->belongsTo(Ddt::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function nature(): BelongsTo
    {
        return $this->belongsTo(Nature::class, 'nature_id');
    }

    public function thirdPartyPriceList(): BelongsTo
    {
        return $this->belongsTo(ThirdPartyPriceList::class, 'third_party_price_list_id');
    }

    public function processingTypeModel(): BelongsTo
    {
        return $this->belongsTo(ProcessingType::class, 'processing_type_id');
    }

    public function serials(): BelongsToMany
    {
        return $this->belongsToMany(ProductSerial::class, 'ddt_item_serials')
            ->withPivotValue('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())
            ->withTimestamps();
    }
}
