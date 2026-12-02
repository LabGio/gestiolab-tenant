<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'shipping_address_id',
        'payment_method_id',
        'customer_subscription_id',
        'order_id',
        'invoice_date',
        'total',
        'status',
        'is_advance',
        'advance_amount',
        'final_invoice_id',
        'notes',

        // FatturaPA (attivo)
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

    protected $guarded = ['id', 'invoice_number'];

    protected $casts = [
        'invoice_date' => 'date',
        'total' => 'decimal:2',
        'is_advance' => 'boolean',
        'advance_amount' => 'decimal:2',

        'fatturapa_sent_at' => 'datetime',
        'fatturapa_accepted_at' => 'datetime',
        'fatturapa_notified_at' => 'datetime',
        'fatturapa_error_details' => 'array',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function shippingAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'shipping_address_id', 'address_id');
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function customerSubscription(): BelongsTo
    {
        return $this->belongsTo(CustomerSubscription::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function finalInvoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'final_invoice_id');
    }

    public function advancesLinkedToFinal(): HasMany
    {
        return $this->hasMany(self::class, 'final_invoice_id');
    }

    public function advanceInvoices(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'advance_invoice_relations',
            'final_invoice_id',
            'advance_invoice_id'
        )->withPivotValue('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())
            ->withPivot('amount_used')->withTimestamps();
    }

    public function finalInvoices(): BelongsToMany
    {
        return $this->belongsToMany(
            self::class,
            'advance_invoice_relations',
            'advance_invoice_id',
            'final_invoice_id'
        )->withPivotValue('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())
            ->withPivot('amount_used')->withTimestamps();
    }

    public function advanceRelations(): HasMany
    {
        return $this->hasMany(AdvanceInvoiceRelation::class, 'final_invoice_id');
    }

    public function usedInAdvanceRelations(): HasMany
    {
        return $this->hasMany(AdvanceInvoiceRelation::class, 'advance_invoice_id');
    }

    public function ddts(): HasMany
    {
        return $this->hasMany(Ddt::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Pagamento::class);
    }

    public function primaNote(): HasMany
    {
        return $this->hasMany(PrimaNota::class)->orderByDesc('data_registrazione')->orderByDesc('id');
    }

    public function scadenze(): HasMany
    {
        return $this->hasMany(Scadenza::class)->orderBy('data_scadenza')->orderBy('id');
    }

    public function isAdvance(): bool
    {
        return (bool) $this->is_advance;
    }

    public function isFinal(): bool
    {
        if ($this->isAdvance()) {
            return false;
        }

        if ($this->relationLoaded('advanceRelations')) {
            return $this->advanceRelations->isNotEmpty();
        }

        return $this->advanceRelations()->exists();
    }

    public function getTotalWithAdvances(): float
    {
        $total = (float) $this->total;

        if (!$this->isFinal()) {
            return round($total, 2);
        }

        $advances = (float) $this->advanceRelations()->sum('amount_used');
        return round($total + $advances, 2);
    }

    public function getResidualAmount(): float
    {
        if ($this->isAdvance()) {
            $base = (float) ($this->advance_amount ?? $this->total ?? 0);
            $paid = (float) $this->payments()->sum('importo');
            return round(max(0, $base - $paid), 2);
        }

        if ($this->isFinal()) {
            $usedAdvances = (float) $this->advanceRelations()->sum('amount_used');
            return round(max(0, (float) $this->total - $usedAdvances), 2);
        }

        return round((float) $this->total, 2);
    }

    public function canBeDeleted(): bool
    {
        if ($this->isAdvance()) {
            return !$this->usedInAdvanceRelations()->exists() && !$this->advancesLinkedToFinal()->exists();
        }

        return !$this->advanceRelations()->exists();
    }

    /**
     * Relazione con le notifiche FatturaPA
     */
    public function fatturapaNotifications(): HasMany
    {
        return $this->hasMany(FatturapaNotification::class);
    }

    public function latestFatturapaNotification(): HasOne
    {
        return $this->hasOne(FatturapaNotification::class)->latestOfMany('received_at');
    }

    /**
     * Scope per fatture inviate a FatturaPA
     */
    public function scopeSentToFatturapa($query)
    {
        return $query->whereNotNull('fatturapa_key');
    }

    /**
     * Scope per status FatturaPA
     */
    public function scopeByFatturapaStatus($query, string $status)
    {
        return $query->where('fatturapa_status', $status);
    }

    /**
     * Verifica se la fattura è stata inviata a FatturaPA
     */
    public function isSentToFatturapa(): bool
    {
        return !empty($this->fatturapa_key);
    }

    public function canSendToFatturapa(): bool
    {
        return !$this->isSentToFatturapa() || $this->isDiscardedByFatturapa();
    }

    public function isDiscardedByFatturapa(): bool
    {
        return (string) $this->fatturapa_status === 'discarded';
    }

    /**
     * Verifica se la fattura è stata accettata da FatturaPA
     */
    public function isAcceptedByFatturapa(): bool
    {
        return $this->fatturapa_status === 'accepted' || !empty($this->fatturapa_accepted_at);
    }

    public function getSdiStateAttribute(): string
    {
        return match ((string) $this->fatturapa_status) {
            'sent' => 'INVIATA',
            'accepted', 'notified' => 'CONSEGNATA',
            'rejected', 'discarded', 'error' => 'SCARTATA',
            default => 'BOZZA',
        };
    }

    protected static function booted()
    {
        static::creating(function (Invoice $invoice) {
            if (empty($invoice->invoice_number)) {
                $year = $invoice->invoice_date
                    ? Carbon::parse($invoice->invoice_date)->year
                    : Carbon::now()->year;

                $seqs = self::whereYear('invoice_date', $year)
                    ->pluck('invoice_number')
                    ->filter()
                    ->map(function ($num) {
                        $pos = strrpos($num, '-');
                        return $pos !== false ? (int) substr($num, $pos + 1) : 0;
                    })->toArray();

                $startYear = config('accounting.document_numbering.start_year');
                $isConfiguredYear = is_numeric($startYear) && (int) $startYear === (int) $year;
                $baseSeq = $isConfiguredYear
                    ? (int) config('accounting.document_numbering.invoice_start', 1)
                    : 1;

                $seq = max(1, $baseSeq);
                while (in_array($seq, $seqs, true)) {
                    $seq++;
                }

                $invoice->invoice_number = sprintf('FAT%d-%06d', $year, $seq);
            }
        });
    }
}
