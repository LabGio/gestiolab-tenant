<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Quote extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'sales_case_id',
        'version_number',
        'parent_quote_id',
        'quote_date',
        'total',
        'status',
    ];

    protected $guarded = ['id', 'quote_number'];

    protected $casts = [
        'quote_date' => 'date',
        'total' => 'decimal:2',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function salesCase(): BelongsTo
    {
        return $this->belongsTo(SalesCase::class);
    }

    public function parentQuote(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_quote_id');
    }

    public function childQuotes(): HasMany
    {
        return $this->hasMany(self::class, 'parent_quote_id')->orderByDesc('version_number')->orderByDesc('id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class);
    }

    protected static function booted()
    {
        static::creating(function (Quote $quote) {
            if (empty($quote->quote_number)) {
                $year = $quote->quote_date
                    ? Carbon::parse($quote->quote_date)->year
                    : Carbon::now()->year;

                $seqs = self::whereYear('quote_date', $year)
                    ->pluck('quote_number')
                    ->filter()
                    ->map(function ($num) {
                        $pos = strrpos($num, '-');
                        return $pos !== false ? (int) substr($num, $pos + 1) : 0;
                    })->toArray();

                $startYear = config('accounting.document_numbering.start_year');
                $isConfiguredYear = is_numeric($startYear) && (int) $startYear === (int) $year;
                $baseSeq = $isConfiguredYear
                    ? (int) config('accounting.document_numbering.quote_start', 1)
                    : 1;

                $seq = max(1, $baseSeq);
                while (in_array($seq, $seqs, true)) {
                    $seq++;
                }

                $quote->quote_number = sprintf('QUO%d-%06d', $year, $seq);
            }
        });
    }

    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }
}
