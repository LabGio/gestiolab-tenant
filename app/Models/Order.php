<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Support\Carbon;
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
    use HasFactory, BelongsToTenant;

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

    // generate order_number per year on creating
    protected static function booted()
    {
        static::creating(function (Order $order) {
            if (empty($order->order_number)) {
                $year = $order->order_date
                    ? Carbon::parse($order->order_date)->year
                    : Carbon::now()->year;

                // get existing sequence numbers for the same year
                $seqs = self::whereYear('order_date', $year)
                    ->pluck('order_number')
                    ->filter()
                    ->map(function ($num) {
                        $pos = strrpos($num, '-');
                        return $pos !== false ? (int) substr($num, $pos + 1) : 0;
                    })->toArray();

                // find first missing positive integer (reclaim deleted numbers)
                $startYear = config('accounting.document_numbering.start_year');
                $isConfiguredYear = is_numeric($startYear) && (int) $startYear === (int) $year;
                $baseSeq = $isConfiguredYear
                    ? (int) config('accounting.document_numbering.order_start', 1)
                    : 1;

                $seq = max(1, $baseSeq);
                while (in_array($seq, $seqs, true)) {
                    $seq++;
                }

                $order->order_number = sprintf('ORD%d-%06d', $year, $seq);
            }
        });
    }

    public function quote()
    {
        return $this->belongsTo(Quote::class);
    }
}
