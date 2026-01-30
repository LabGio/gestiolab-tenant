<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modello per la gestione degli elementi dell'ordine.
 *
 * @package App\Models
 */
class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'nameproduct',
        'description',
        'sku',
        'barcode',
        'quantity',
        'price',
        'subtotal',
        'vat_rate',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'subtotal' => 'decimal:2',
        'vat_rate' => 'decimal:2',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function ddtItems(): HasMany
    {
        return $this->hasMany(DdtItem::class);
    }

    public function getShippedQuantityAttribute(): int
    {
        // Sum quantities shipped across all linked DDT items
        return (int) ($this->ddtItems()->sum('quantity') ?? 0);
    }

    public function getRemainingQuantityAttribute(): int
    {
        $remaining = (int) $this->quantity - (int) $this->shipped_quantity;
        return max(0, $remaining);
    }
}
