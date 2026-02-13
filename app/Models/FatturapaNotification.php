<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

use App\Models\ReceivedInvoice;

class FatturapaNotification extends Model
{
    use HasFactory;

    protected $table = 'fatturapa_notifications';

    protected $fillable = [
        'invoice_id',
        'received_invoice_id',
        'notification_type',
        'fatturapa_notification_id',
        'status',
        'notification_data',
        'description',
        'file_name',
        'file_path',
        'received_at',
        'processed_at',
    ];

    protected $casts = [
        'notification_data' => 'array',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Relazione con Invoice
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Relazione con ReceivedInvoice (passivo)
     */
    public function receivedInvoice(): BelongsTo
    {
        return $this->belongsTo(ReceivedInvoice::class);
    }

    /**
     * Scope per notifiche non processate
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope per tipo di notifica
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('notification_type', $type);
    }

    /**
     * Marca la notifica come processata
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
     * Marca la notifica come fallita
     */
    public function markAsFailed(): self
    {
        $this->update(['status' => 'failed']);
        return $this;
    }
}
