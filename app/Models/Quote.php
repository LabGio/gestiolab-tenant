<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasDocumentNumber;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Quote extends Model
{
    use HasFactory, HasDocumentNumber;
    use BelongsToTenant { save as private saveForTenant; }

    private const DOCUMENT_TYPE = 'quote';
    private const DOCUMENT_NUMBER = 'quote_number';
    private const DOCUMENT_DATE = 'quote_date';

    public function save(array $options = []): bool
    {
        return $this->saveNumberedDocument($options);
    }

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

    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }
}
