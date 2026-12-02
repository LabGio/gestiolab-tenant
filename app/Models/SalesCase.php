<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesCase extends Model
{
    use HasFactory, BelongsToTenant;

    public const STATUS_UNASSIGNED = 'unassigned';
    public const STATUS_PENDING = 'pending';
    public const STATUS_REJECTED_BY_AGENT = 'rejected_by_agent';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_WON = 'won';
    public const STATUS_LOST = 'lost';
    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_LABELS = [
        self::STATUS_UNASSIGNED => 'Non assegnata',
        self::STATUS_PENDING => 'Assegnata',
        self::STATUS_REJECTED_BY_AGENT => 'Rifiutata agente',
        self::STATUS_ACCEPTED => 'Accettata',
        self::STATUS_IN_PROGRESS => 'In lavorazione',
        self::STATUS_WON => 'Chiusa con successo',
        self::STATUS_LOST => 'Persa',
        self::STATUS_ON_HOLD => 'In sospeso',
    ];

    protected $fillable = [
        'tenant_id',
        'customer_id',
        'agent_id',
        'product_id',
        'current_quote_id',
        'title',
        'description',
        'internal_notes',
        'agent_notes',
        'status',
        'result_reason',
        'priority',
        'expected_value',
        'accepted_at',
        'closed_at',
        'last_outcome_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'expected_value' => 'decimal:2',
        'accepted_at' => 'datetime',
        'closed_at' => 'datetime',
        'last_outcome_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'current_quote_id');
    }

    public function currentQuote(): BelongsTo
    {
        return $this->belongsTo(Quote::class, 'current_quote_id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class, 'sales_case_id')->orderByDesc('version_number')->orderByDesc('id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public static function openStatuses(): array
    {
        return [
            self::STATUS_UNASSIGNED,
            self::STATUS_PENDING,
            self::STATUS_ACCEPTED,
            self::STATUS_IN_PROGRESS,
            self::STATUS_ON_HOLD,
        ];
    }

    public function isClosed(): bool
    {
        return in_array($this->status, [self::STATUS_WON, self::STATUS_LOST], true);
    }
}
