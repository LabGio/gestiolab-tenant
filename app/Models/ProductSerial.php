<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class ProductSerial extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'product_id',
        'serial_number',
        'status',
        'sold_at',
        'invoice_id',
        'invoice_item_id',
        'received_invoice_id',
        'notes',
    ];

    protected $casts = [
        'sold_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class);
    }

    public function receivedInvoice(): BelongsTo
    {
        return $this->belongsTo(ReceivedInvoice::class);
    }

    public function ddtItems(): BelongsToMany
    {
        return $this->belongsToMany(DdtItem::class, 'ddt_item_serials')
            ->withPivotValue('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())
            ->withTimestamps();
    }
}
