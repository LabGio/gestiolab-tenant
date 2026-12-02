<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'product_id',
        'ddt_id',
        'received_invoice_id',
        'received_invoice_line_id',
        'direction',
        'quantity',
        'reason',
        'created_by',
        'notes',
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

    public function ddt(): BelongsTo
    {
        return $this->belongsTo(Ddt::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function receivedInvoiceLine(): BelongsTo
    {
        return $this->belongsTo(ReceivedInvoiceLine::class);
    }
}
