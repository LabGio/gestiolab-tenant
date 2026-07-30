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

    public const STATUS_RECEIVED = 'received';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = [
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
        return $query->where('status', self::STATUS_RECEIVED);
    }

    /**
     * Scope per fatture processate
     */
    public function scopeProcessed($query)
    {
        return $query->where('status', self::STATUS_PROCESSED);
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
        if (! $this->canBeMarkedAsProcessed()) {
            return $this;
        }

        $this->update([
            'status' => self::STATUS_PROCESSED,
            'processed_at' => now(),
        ]);

        return $this;
    }

    public function canBeMarkedAsProcessed(): bool
    {
        return $this->status === self::STATUS_RECEIVED;
    }

    public function canBeReopened(): bool
    {
        return in_array($this->status, [self::STATUS_PROCESSED, self::STATUS_ARCHIVED], true);
    }

    public function shouldBeArchived(): bool
    {
        $scadenze = $this->relationLoaded('scadenze')
            ? $this->scadenze
            : $this->scadenze()->get();

        if ($scadenze->isEmpty()) {
            return false;
        }

        return $scadenze->every(function (Scadenza $scadenza): bool {
            return $scadenza->stato === 'paid' && (float) $scadenza->residuo <= 0.00001;
        });
    }

    /**
     * Marca la fattura come archiviata
     */
    public function markAsArchived(): self
    {
        $this->update(['status' => self::STATUS_ARCHIVED]);
        return $this;
    }

    public function markAsReceived(): self
    {
        $this->update([
            'status' => self::STATUS_RECEIVED,
            'processed_at' => null,
        ]);

        return $this;
    }
}
