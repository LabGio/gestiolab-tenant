<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    use HasFactory;

    protected $fillable = [
        'customer_id',
        'shipping_address_id',
        'customer_subscription_id',
        'order_id',
        'invoice_date',
        'total',
        'status',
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

    public function customerSubscription(): BelongsTo
    {
        return $this->belongsTo(CustomerSubscription::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function ddts(): HasMany
    {
        return $this->hasMany(Ddt::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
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

    /**
     * Verifica se la fattura è stata accettata da FatturaPA
     */
    public function isAcceptedByFatturapa(): bool
    {
        return $this->fatturapa_status === 'accepted' || !empty($this->fatturapa_accepted_at);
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

                $seq = 1;
                while (in_array($seq, $seqs, true)) {
                    $seq++;
                }

                $invoice->invoice_number = sprintf('FAT%d-%06d', $year, $seq);
            }
        });
    }
}
