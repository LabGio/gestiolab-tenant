<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Modello per la gestione dei prodotti.
 */
class Product extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

    public const SKU_MAX_LENGTH = 25;

    public const SKU_PATTERN = '/^[A-Za-z0-9-]{1,25}$/';

    protected $fillable = [
        'tenant_id',
        'sku',
        'barcode',
        'name',
        'description',
        'cost_price',
        'selling_price',
        'vat_rate',
        'nature_id',
        'stock',
        'minimum_stock',
        'tracks_stock',
        'category_id',
        'is_active',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'nature_id' => 'integer',
        'stock' => 'decimal:3',
        'minimum_stock' => 'decimal:3',
        'tracks_stock' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function nature(): BelongsTo
    {
        return $this->belongsTo(Nature::class, 'nature_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    public function receivedInvoiceLines(): HasMany
    {
        return $this->hasMany(ReceivedInvoiceLine::class);
    }

    public function thirdPartyPriceLists(): HasMany
    {
        return $this->hasMany(ThirdPartyPriceList::class);
    }
}
