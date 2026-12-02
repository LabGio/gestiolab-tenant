<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Invoice;

class CreditNote extends Model
{
    use HasFactory, SoftDeletes, BelongsToTenant;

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

    protected static function booted()
    {
        static::creating(function (CreditNote $creditNote) {
            if (empty($creditNote->credit_note_number)) {
                $year = $creditNote->credit_note_date
                    ? Carbon::parse($creditNote->credit_note_date)->year
                    : Carbon::now()->year;

                $seqs = self::whereYear('credit_note_date', $year)
                    ->pluck('credit_note_number')
                    ->filter()
                    ->map(function ($num) {
                        $pos = strrpos((string) $num, '-');
                        return $pos !== false ? (int) substr((string) $num, $pos + 1) : 0;
                    })->toArray();

                $startYear = config('accounting.document_numbering.start_year');
                $isConfiguredYear = is_numeric($startYear) && (int) $startYear === (int) $year;
                $baseSeq = $isConfiguredYear
                    ? (int) config('accounting.document_numbering.credit_note_start', 1)
                    : 1;

                $seq = max(1, $baseSeq);
                while (in_array($seq, $seqs, true)) {
                    $seq++;
                }

                $creditNote->credit_note_number = sprintf('NC%d-%06d', $year, $seq);
            }
        });
    }
}
