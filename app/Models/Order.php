<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasDocumentNumber;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Modello per la gestione degli ordini.
 *
 * @package App\Models
 */
class Order extends Model
{
    use HasFactory, HasDocumentNumber;
    use BelongsToTenant { save as private saveForTenant; }

    private const DOCUMENT_TYPE = 'order';
    private const DOCUMENT_NUMBER = 'order_number';
    private const DOCUMENT_DATE = 'order_date';

    public function save(array $options = []): bool
    {
        return $this->saveNumberedDocument($options);
    }

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'quote_id',
        'order_date',
        'total',
        'status',
        'notes',
    ];

    // ensure order_number is not mass-assignable
    protected $guarded = ['id', 'order_number'];

    /**
     * Cast degli attributi per ottenere oggetti Carbon e formattazione numerica coerente.
     * - `order_date` come date (Carbon)
     * - `total` come decimal con 2 decimali
     */
    protected $casts = [
        'order_date' => 'date',
        'total' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function ddts(): HasMany
    {
        return $this->hasMany(Ddt::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function quote()
    {
        return $this->belongsTo(Quote::class);
    }
}
