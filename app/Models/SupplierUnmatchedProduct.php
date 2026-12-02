<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierUnmatchedProduct extends Model
{
    use HasFactory, BelongsToTenant;

    public const STATUS_OPEN = 'open';
    public const STATUS_IGNORED = 'ignored';
    public const STATUS_RESOLVED = 'resolved';

    protected $fillable = [
        'tenant_id',
        'supplier_id',
        'description',
        'status',
        'occurrences',
        'first_seen_at',
        'last_seen_at',
        'resolved_at',
        'resolved_product_id',
        'sample_context',
    ];

    protected $casts = [
        'occurrences' => 'integer',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'resolved_at' => 'datetime',
        'sample_context' => 'array',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function scopeOpen($query)
    {
        return $query->where('status', self::STATUS_OPEN);
    }

    public function markIgnored(): void
    {
        $this->forceFill([
            'status' => self::STATUS_IGNORED,
            'resolved_at' => now(),
            'resolved_product_id' => null,
        ])->save();
    }

    public function markResolved(int $productId): void
    {
        $this->forceFill([
            'status' => self::STATUS_RESOLVED,
            'resolved_at' => now(),
            'resolved_product_id' => $productId,
        ])->save();
    }

    public static function record(int $supplierId, string $description, array $context = []): void
    {
        $now = now();

        /** @var self $row */
        $row = self::query()->firstOrNew([
            'supplier_id' => $supplierId,
            'description' => $description,
        ]);

        if (!$row->exists) {
            $row->status = self::STATUS_OPEN;
            $row->occurrences = 1;
            $row->first_seen_at = $now;
        } else {
            $row->occurrences = (int) ($row->occurrences ?? 0) + 1;

            if ($row->status === self::STATUS_RESOLVED) {
                $row->status = self::STATUS_OPEN;
                $row->resolved_at = null;
                $row->resolved_product_id = null;
            }
        }

        $row->last_seen_at = $now;

        if (!empty($context) && empty($row->sample_context)) {
            $row->sample_context = $context;
        }

        $row->save();
    }
}
