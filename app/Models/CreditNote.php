<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasDocumentNumber;
use App\Models\Invoice;

class CreditNote extends Model
{
    use HasFactory, SoftDeletes, HasDocumentNumber;
    use BelongsToTenant { save as private saveForTenant; }

    private const DOCUMENT_TYPE = 'credit_note';
    private const DOCUMENT_NUMBER = 'credit_note_number';
    private const DOCUMENT_DATE = 'credit_note_date';

    public function save(array $options = []): bool
    {
        return $this->saveNumberedDocument($options);
    }

    protected $fillable = [
        'tenant_id',
        'invoice_id',
        'customer_id',
        'credit_note_date',
        'total',
        'status',
        'notes',
        'refund_method',
        'refund_date',
        'refund_reference',

        // FatturaPA (ciclo attivo)
        'fatturapa_key',
        'fatturapa_status',
        'fatturapa_id',
        'fatturapa_progressive',
        'fatturapa_sent_at',
        'fatturapa_accepted_at',
        'fatturapa_notified_at',
        'fatturapa_error_message',
        'fatturapa_error_details',
        'fatturapa_xml_path',
        'fatturapa_receipt_path',
    ];

    protected $guarded = ['id', 'credit_note_number'];

    protected $casts = [
        'credit_note_date' => 'date',
        'refund_date' => 'date',
        'total' => 'decimal:2',

        'fatturapa_sent_at' => 'datetime',
        'fatturapa_accepted_at' => 'datetime',
        'fatturapa_notified_at' => 'datetime',
        'fatturapa_error_details' => 'array',
    ];

    public function isSentToFatturapa(): bool
    {
        return !empty($this->fatturapa_key);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(CreditNoteItem::class);
    }

}
