<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvoiceItem extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'invoice_id',
        'product_id',
        'conto_id',
        'codice_iva_id',
        'nameproduct',
        'description',
        'sku',
        'barcode',
        'quantity',
        'price',
        'vat_rate',
        'nature_id',
        'subtotal',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'price' => 'decimal:2',
        'vat_rate' => 'decimal:2',
        'conto_id' => 'integer',
        'codice_iva_id' => 'integer',
        'nature_id' => 'integer',
        'subtotal' => 'decimal:2',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function conto(): BelongsTo
    {
        return $this->belongsTo(Conto::class);
    }

    public function codiceIva(): BelongsTo
    {
        return $this->belongsTo(CodiceIva::class, 'codice_iva_id');
    }

    public function nature(): BelongsTo
    {
        return $this->belongsTo(Nature::class, 'nature_id');
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
    }

    public function ddtItems(): HasMany
    {
        return $this->hasMany(DdtItem::class);
    }

    public function getShippedQuantityAttribute(): float
    {
        return round((float) ($this->ddtItems()->sum('quantity') ?? 0), 3);
    }

    public function getRemainingQuantityAttribute(): float
    {
        $remaining = round((float) $this->quantity - (float) $this->shipped_quantity, 3);
        return max(0, $remaining);
    }
}
