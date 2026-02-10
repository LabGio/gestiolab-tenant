<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvoiceItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_id',
        'product_id',
        'nameproduct',
        'description',
        'sku',
        'barcode',
        'quantity',
        'price',
        'vat_rate',
        'subtotal',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
    }

    public function ddtItems(): HasMany
    {
        return $this->hasMany(DdtItem::class);
    }

    public function getShippedQuantityAttribute(): int
    {
        return (int) ($this->ddtItems()->sum('quantity') ?? 0);
    }

    public function getRemainingQuantityAttribute(): int
    {
        $remaining = (int) $this->quantity - (int) $this->shipped_quantity;
        return max(0, $remaining);
    }
}
