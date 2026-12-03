<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Models\Concerns\BelongsToTenant;
use App\Services\TenantContext;
use App\Services\TenantFeatures;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Auth\Access\AuthorizationException;
use LogicException;

class WorkOrder extends Model
{
    use HasFactory, BelongsToTenant;

    protected static function booted(): void
    {
        static::addGlobalScope('enabled_assistance', function ($query): void {
            if (!app(TenantFeatures::class)->enabled('assistance')) {
                $query->where(function ($query): void {
                    $query->whereNull('work_orders.work_orderable_type')
                        ->orWhere('work_orders.work_orderable_type', '!=', (new Ticket())->getMorphClass());
                });
            }
        });

        static::saving(function (self $workOrder): void {
            if ($workOrder->exists && !$workOrder->isDirty(['work_orderable_type', 'work_orderable_id'])) {
                return;
            }

            $type = $workOrder->work_orderable_type;
            $id = $workOrder->work_orderable_id;
            if ($type === null && $id === null) {
                return;
            }

            if ($type === null || $id === null) {
                throw new AuthorizationException('Documento della WorkOrder non valido.');
            }

            $modelClass = Relation::getMorphedModel($type) ?? $type;
            if (!$id || !in_array($modelClass, [Ddt::class, Ticket::class], true)) {
                throw new AuthorizationException('Documento della WorkOrder non valido.');
            }

            try {
                $tenantId = app(TenantContext::class)->current()->getKey();
            } catch (LogicException) {
                throw new AuthorizationException('Contesto aziendale obbligatorio.');
            }

            $owner = $modelClass::withoutGlobalScopes()->find($id);
            if (!$owner || (int) $owner->tenant_id !== (int) $tenantId) {
                throw new AuthorizationException('Il documento della WorkOrder appartiene ad un altro tenant.');
            }
        });
    }

    public const STATUS_OPEN = 'open';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_SIGNED = 'signed';
    public const STATUS_CLOSED = 'closed';

    public const EDITABLE_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_SIGNED,
    ];

    public const STATUS_LABELS = [
        self::STATUS_OPEN => 'Aperta',
        self::STATUS_IN_PROGRESS => 'In corso',
        self::STATUS_COMPLETED => 'Completata',
        self::STATUS_SIGNED => 'Firmata',
        self::STATUS_CLOSED => 'Chiusa',
    ];

    public const STATUS_BADGE_CLASSES = [
        self::STATUS_OPEN => 'bg-secondary',
        self::STATUS_IN_PROGRESS => 'bg-warning text-dark',
        self::STATUS_COMPLETED => 'bg-success',
        self::STATUS_SIGNED => 'bg-primary',
        self::STATUS_CLOSED => 'bg-dark',
    ];

    public const WORKER_MANAGEABLE_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
    ];

    protected $fillable = [
        'tenant_id',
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
        'closed_at',
        'closed_by_type',
        'closed_by_id',
        'reopened_at',
        'reopened_by_type',
        'reopened_by_id',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'closed_at' => 'datetime',
        'reopened_at' => 'datetime',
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
            ->withPivotValue('tenant_id', app(TenantContext::class)->current()->getKey())
            ->withTimestamps();
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(WorkOrderTimeEntry::class);
    }

    public function ddts(): HasMany
    {
        return $this->hasMany(Ddt::class)->orderByDesc('ddt_date')->orderByDesc('id');
    }

    public function signature(): HasOne
    {
        return $this->hasOne(WorkOrderSignature::class);
    }

    public function closedBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'closed_by_type', 'closed_by_id');
    }

    public function reopenedBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'reopened_by_type', 'reopened_by_id');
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

    public static function editableStatusLabels(): array
    {
        return array_intersect_key(self::STATUS_LABELS, array_flip(self::EDITABLE_STATUSES));
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function isEditable(): bool
    {
        return !$this->isClosed();
    }

    public function canBeClosed(): bool
    {
        return $this->status === self::STATUS_SIGNED;
    }

    public function canBeReopened(): bool
    {
        return $this->isClosed();
    }

    public function reopenedStatus(): string
    {
        if ($this->signature) {
            return self::STATUS_SIGNED;
        }

        if ($this->completed_at) {
            return self::STATUS_COMPLETED;
        }

        if ($this->started_at) {
            return self::STATUS_IN_PROGRESS;
        }

        return self::STATUS_OPEN;
    }

    public function closeByActor(?EloquentModel $actor = null): void
    {
        $payload = [
            'status' => self::STATUS_CLOSED,
            'closed_at' => now(),
            'reopened_at' => null,
            'reopened_by_type' => null,
            'reopened_by_id' => null,
        ];

        if ($actor) {
            $payload['closed_by_type'] = $actor->getMorphClass();
            $payload['closed_by_id'] = $actor->getKey();
        } else {
            $payload['closed_by_type'] = null;
            $payload['closed_by_id'] = null;
        }

        $this->forceFill($payload)->save();
    }

    public function reopenByActor(?EloquentModel $actor = null): void
    {
        $payload = [
            'status' => $this->reopenedStatus(),
            'reopened_at' => now(),
        ];

        if ($actor) {
            $payload['reopened_by_type'] = $actor->getMorphClass();
            $payload['reopened_by_id'] = $actor->getKey();
        } else {
            $payload['reopened_by_type'] = null;
            $payload['reopened_by_id'] = null;
        }

        $this->forceFill($payload)->save();
    }
}
