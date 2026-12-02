<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdvanceInvoiceRelation extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'advance_invoice_id',
        'final_invoice_id',
        'amount_used',
    ];

    protected $casts = [
        'amount_used' => 'decimal:2',
    ];

    public function advanceInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'advance_invoice_id');
    }

    public function finalInvoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'final_invoice_id');
    }
}
