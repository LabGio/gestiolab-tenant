<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Modello per la gestione degli elementi dell'ordine.
 *
 * @package App\Models
 */
class OrderItem extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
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
        'quantity' => 'decimal:3',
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

    public function getShippedQuantityAttribute(): float
    {
        // Sum quantities shipped across all linked DDT items
        return round((float) ($this->ddtItems()->sum('quantity') ?? 0), 3);
    }

    public function getRemainingQuantityAttribute(): float
    {
        $remaining = round((float) $this->quantity - (float) $this->shipped_quantity, 3);
        return max(0, $remaining);
    }
}
