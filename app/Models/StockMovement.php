<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'received_invoice_id',
        'received_invoice_line_id',
        'direction',
        'quantity',
        'reason',
        'meta',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'meta' => 'array',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function receivedInvoice(): BelongsTo
    {
        return $this->belongsTo(ReceivedInvoice::class);
    }

    public function receivedInvoiceLine(): BelongsTo
    {
        return $this->belongsTo(ReceivedInvoiceLine::class);
    }
}
