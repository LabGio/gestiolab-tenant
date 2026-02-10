<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Ddt extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'shipping_address_id',
        'order_id',
        'invoice_id',
        'ddt_date',
        'total',
        'status',
        'notes',
    ];

    protected $guarded = ['id', 'ddt_number'];

    protected $casts = [
        'ddt_date' => 'date',
        'total' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function shippingAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'shipping_address_id', 'address_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DdtItem::class);
    }

    public function workOrder(): HasOne
    {
        return $this->hasOne(WorkOrder::class);
    }

    protected static function booted()
    {
        static::creating(function (Ddt $ddt) {
            if (empty($ddt->ddt_number)) {
                $year = $ddt->ddt_date
                    ? Carbon::parse($ddt->ddt_date)->year
                    : Carbon::now()->year;

                $seqs = self::whereYear('ddt_date', $year)
                    ->pluck('ddt_number')
                    ->filter()
                    ->map(function ($num) {
                        $pos = strrpos($num, '-');
                        return $pos !== false ? (int) substr($num, $pos + 1) : 0;
                    })->toArray();

                $seq = 1;
                while (in_array($seq, $seqs, true)) {
                    $seq++;
                }

                $ddt->ddt_number = sprintf('DDT%d-%06d', $year, $seq);
            }
        });
    }
}
