<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Auth\Access\AuthorizationException;
use App\Services\TenantFeatures;

class Ddt extends Model
{
    use HasFactory;
    use BelongsToTenant {
        save as private saveForTenant;
        delete as private deleteForTenant;
    }

    public function save(array $options = []): bool
    {
        $this->assertWritable();

        return $this->saveForTenant($options);
    }

    public function delete()
    {
        $this->assertWritable();

        return $this->deleteForTenant();
    }

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'shipping_address_id',
        'order_id',
        'invoice_id',
        'work_order_id',
        'ddt_date',
        'total',
        'status',
        'packages_count',
        'goods_appearance',
        'transportation_method',
        'freight_type',
        'reason',
        'driver_signature',
        'driver_signature_path',
        'recipient_signature',
        'recipient_signature_path',
        'ddt_type',
        'inbound_ddt_id',
        'principal_customer_id',
        'notes',
    ];

    protected $guarded = ['id', 'ddt_number'];

    protected $casts = [
        'ddt_date' => 'date',
        'total' => 'decimal:2',
        'packages_count' => 'integer',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function shippingAddress(): BelongsTo
    {
        return $this->belongsTo(Address::class, 'shipping_address_id', 'address_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function inboundDdt(): BelongsTo
    {
        return $this->belongsTo(InboundDdt::class, 'inbound_ddt_id');
    }

    public function principalCustomer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'principal_customer_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DdtItem::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function scopeType($query, string $type)
    {
        return $query->where('ddt_type', $type);
    }

    public function isThirdPartyOutbound(): bool
    {
        return $this->ddt_type === 'third_party_outbound';
    }

    public function isReadOnly(): bool
    {
        $originalType = $this->getRawOriginal('ddt_type');
        if ($this->exists && !array_key_exists('ddt_type', $this->getRawOriginal())) {
            $originalType = $this->newQuery()->whereKey($this->getKey())->firstOrFail(['ddt_type'])->ddt_type;
        }

        return ($this->isThirdPartyOutbound() || $originalType === 'third_party_outbound')
            && !app(TenantFeatures::class)->enabled('third_party');
    }

    public function assertWritable(): void
    {
        if ($this->isReadOnly()) {
            throw new AuthorizationException('DDT conto terzi consultabile in sola lettura.');
        }
    }

    protected static function booted()
    {
        static::creating(function (Ddt $ddt) {
            if (empty($ddt->ddt_number)) {
                $year = $ddt->ddt_date
                    ? Carbon::parse($ddt->ddt_date)->year
                    : Carbon::now()->year;

                $seqs = self::whereYear('ddt_date', $year)
                    ->pluck('ddt_number')
                    ->filter()
                    ->map(function ($num) {
                        $pos = strrpos($num, '-');
                        return $pos !== false ? (int) substr($num, $pos + 1) : 0;
                    })->toArray();

                $startYear = config('accounting.document_numbering.start_year');
                $isConfiguredYear = is_numeric($startYear) && (int) $startYear === (int) $year;
                $baseSeq = $isConfiguredYear
                    ? (int) config('accounting.document_numbering.ddt_start', 1)
                    : 1;

                $seq = max(1, $baseSeq);
                while (in_array($seq, $seqs, true)) {
                    $seq++;
                }

                $ddt->ddt_number = sprintf('DDT%d-%06d', $year, $seq);
            }
        });
    }
}
