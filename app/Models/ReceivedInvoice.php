<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

use App\Models\FatturapaNotification;

class ReceivedInvoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'supplier_id',
        'fatturapa_key',
        'invoice_number',
        'invoice_date',
        'supplier_vat',
        'supplier_name',
        'supplier_address',
        'subtotal',
        'vat_amount',
        'total',
        'xml_file_path',
        'xml_file_name',
        'status',
        'notes',
        'xml_metadata',
        'transmission_date',
        'notification_id',
        'received_at',
        'downloaded_at',
        'processed_at',
    ];

    protected $casts = [
        'xml_metadata' => 'array',
        'invoice_date' => 'date',
        'received_at' => 'datetime',
        'downloaded_at' => 'datetime',
        'processed_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'vat_amount' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    /**
     * Relazione con il cliente
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function serials(): HasMany
    {
        return $this->hasMany(ProductSerial::class);
    }

    public function fatturapaNotifications(): HasMany
    {
        return $this->hasMany(FatturapaNotification::class);
    }

    public function primaNote(): HasMany
    {
        return $this->hasMany(PrimaNota::class);
    }

    public function scadenze(): HasMany
    {
        return $this->hasMany(Scadenza::class);
    }

    public function pagamenti(): HasMany
    {
        return $this->hasMany(Pagamento::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ReceivedInvoiceLine::class);
    }

    /**
     * Scope per fatture ricevute
     */
    public function scopeReceived($query)
    {
        return $query->where('status', 'received');
    }

    /**
     * Scope per fatture processate
     */
    public function scopeProcessed($query)
    {
        return $query->where('status', 'processed');
    }

    /**
     * Scope per fornitore
     */
    public function scopeBySupplier($query, string $vat)
    {
        return $query->where('supplier_vat', $vat);
    }

    /**
     * Marca la fattura come processata
     */
    public function markAsProcessed(): self
    {
        $this->update([
            'status' => 'processed',
            'processed_at' => now(),
        ]);

        return $this;
    }

    /**
     * Marca la fattura come archiviata
     */
    public function markAsArchived(): self
    {
        $this->update(['status' => 'archived']);
        return $this;
    }
}
