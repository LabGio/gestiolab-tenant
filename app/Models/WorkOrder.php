<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class WorkOrder extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_SIGNED = 'signed';

    public const STATUS_LABELS = [
        self::STATUS_OPEN => 'Aperta',
        self::STATUS_IN_PROGRESS => 'In corso',
        self::STATUS_COMPLETED => 'Completata',
        self::STATUS_SIGNED => 'Firmata',
    ];

    public const STATUS_BADGE_CLASSES = [
        self::STATUS_OPEN => 'bg-secondary',
        self::STATUS_IN_PROGRESS => 'bg-warning text-dark',
        self::STATUS_COMPLETED => 'bg-success',
        self::STATUS_SIGNED => 'bg-primary',
    ];

    public const WORKER_MANAGEABLE_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
    ];

    protected $fillable = [
        'work_orderable_type',
        'work_orderable_id',
        'team_id',
        'status',
        'job_description',
        'internal_notes',
        'customer_notes',
        'scheduled_at',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function workOrderable(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'work_orderable_type', 'work_orderable_id');
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(WorkTeam::class, 'team_id');
    }

    public function workers(): BelongsToMany
    {
        return $this->belongsToMany(Worker::class, 'work_order_worker')
            ->withTimestamps();
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(WorkOrderTimeEntry::class);
    }

    public function signature(): HasOne
    {
        return $this->hasOne(WorkOrderSignature::class);
    }

    public function isAccessibleByWorker(Worker $worker): bool
    {
        if ($this->workers()->where('workers.id', $worker->id)->exists()) {
            return true;
        }

        if (!empty($this->team_id)) {
            return $worker->teams()->where('work_teams.id', $this->team_id)->exists();
        }

        return false;
    }

    public function getContextTypeLabelAttribute(): string
    {
        return match (true) {
            $this->workOrderable instanceof Ticket => 'Ticket',
            $this->workOrderable instanceof Ddt => 'DDT',
            default => 'WorkOrder',
        };
    }

    public function getContextReferenceAttribute(): string
    {
        return match (true) {
            $this->workOrderable instanceof Ticket => '#' . $this->workOrderable->id,
            $this->workOrderable instanceof Ddt => ($this->workOrderable->ddt_number ?: ('#' . $this->workOrderable->id)),
            default => '#' . $this->id,
        };
    }

    public function getContextCustomerNameAttribute(): ?string
    {
        return match (true) {
            $this->workOrderable instanceof Ticket => $this->workOrderable->customer?->company_name,
            $this->workOrderable instanceof Ddt => $this->workOrderable->customer?->company_name,
            default => null,
        };
    }

    public function getContextTitleAttribute(): ?string
    {
        return match (true) {
            $this->workOrderable instanceof Ticket => $this->workOrderable->title,
            default => null,
        };
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
