<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InboundDdtItem extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'inbound_ddt_id',
        'product_id',
        'quantity',
        'batch',
        'line_notes',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
    ];

    public function inboundDdt(): BelongsTo
    {
        return $this->belongsTo(InboundDdt::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
