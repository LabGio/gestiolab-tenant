<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'invoice_date',
        'total',
        'status',
        'notes',
    ];

    protected $guarded = ['id', 'invoice_number'];

    protected $casts = [
        'invoice_date' => 'date',
        'total' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    protected static function booted()
    {
        static::creating(function (Invoice $invoice) {
            if (empty($invoice->invoice_number)) {
                $year = $invoice->invoice_date
                    ? Carbon::parse($invoice->invoice_date)->year
                    : Carbon::now()->year;

                $seqs = self::whereYear('invoice_date', $year)
                    ->pluck('invoice_number')
                    ->filter()
                    ->map(function ($num) {
                        $pos = strrpos($num, '-');
                        return $pos !== false ? (int) substr($num, $pos + 1) : 0;
                    })->toArray();

                $seq = 1;
                while (in_array($seq, $seqs, true)) {
                    $seq++;
                }

                $invoice->invoice_number = sprintf('FAT%d-%06d', $year, $seq);
            }
        });
    }
}
