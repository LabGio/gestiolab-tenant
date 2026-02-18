<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierUnmatchedProduct extends Model
{
    use HasFactory;

    protected $fillable = [
        'supplier_id',
        'description',
        'occurrences',
        'first_seen_at',
        'last_seen_at',
        'sample_context',
    ];

    protected $casts = [
        'occurrences' => 'integer',
        'first_seen_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'sample_context' => 'array',
    ];

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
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
            $row->occurrences = 1;
            $row->first_seen_at = $now;
        } else {
            $row->occurrences = (int) ($row->occurrences ?? 0) + 1;
        }

        $row->last_seen_at = $now;

        if (!empty($context) && empty($row->sample_context)) {
            $row->sample_context = $context;
        }

        $row->save();
    }
}
