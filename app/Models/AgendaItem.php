<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Support\Carbon;

class AgendaItem extends Model
{
    use HasFactory, BelongsToTenant;

    public const RECURRENCE_NONE = 'none';
    public const RECURRENCE_DAILY = 'daily';
    public const RECURRENCE_WEEKLY = 'weekly';
    public const RECURRENCE_MONTHLY = 'monthly';
    public const RECURRENCE_YEARLY = 'yearly';

    public const STATUS_OPEN = 'open';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const VISIBILITY_ADMIN_ONLY = 'admin_only';
    public const VISIBILITY_ADMIN_AGENTS = 'admin_agents';
    public const VISIBILITY_ADMIN_WORKERS = 'admin_workers';
    public const VISIBILITY_ADMIN_AGENT = 'admin_agent';
    public const VISIBILITY_ADMIN_WORKER = 'admin_worker';
    public const VISIBILITY_EVERYONE = 'everyone';

    public const STATUS_LABELS = [
        self::STATUS_OPEN => 'Aperto',
        self::STATUS_COMPLETED => 'Completato',
        self::STATUS_CANCELLED => 'Annullato',
    ];

    public const STATUS_BADGE_CLASSES = [
        self::STATUS_OPEN => 'text-bg-primary',
        self::STATUS_COMPLETED => 'text-bg-success',
        self::STATUS_CANCELLED => 'text-bg-dark',
    ];

    public const VISIBILITY_LABELS = [
        self::VISIBILITY_ADMIN_ONLY => 'Solo admin',
        self::VISIBILITY_ADMIN_AGENTS => 'Admin e agenti',
        self::VISIBILITY_ADMIN_WORKERS => 'Admin e operai',
        self::VISIBILITY_ADMIN_AGENT => 'Admin e agente specifico',
        self::VISIBILITY_ADMIN_WORKER => 'Admin e operaio specifico',
        self::VISIBILITY_EVERYONE => 'Tutti',
    ];

    public const REMINDER_PRESETS = [
        15 => '15 minuti prima',
        60 => '1 ora prima',
        180 => '3 ore prima',
        1440 => '1 giorno prima',
        2880 => '2 giorni prima',
    ];

    public const RECURRENCE_LABELS = [
        self::RECURRENCE_NONE => 'No',
        self::RECURRENCE_DAILY => 'Ogni giorno',
        self::RECURRENCE_WEEKLY => 'Ogni settimana',
        self::RECURRENCE_MONTHLY => 'Ogni mese',
        self::RECURRENCE_YEARLY => 'Ogni anno',
    ];

    protected $fillable = [
        'tenant_id',
        'subject_id',
        'customer_name',
        'reason',
        'notes',
        'scheduled_at',
        'due_at',
        'status',
        'recurrence_frequency',
        'visibility_scope',
        'assigned_agent_id',
        'assigned_worker_id',
        'send_login_alert',
        'send_email',
        'recurrence_parent_id',
        'created_by_type',
        'created_by_id',
        'updated_by_type',
        'updated_by_id',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'due_at' => 'datetime',
        'send_login_alert' => 'boolean',
        'send_email' => 'boolean',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'assigned_agent_id');
    }

    public function assignedWorker(): BelongsTo
    {
        return $this->belongsTo(Worker::class, 'assigned_worker_id');
    }

    public function createdBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'created_by_type', 'created_by_id');
    }

    public function updatedBy(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'updated_by_type', 'updated_by_id');
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(AgendaItemReminder::class);
    }

    public function recurrenceParent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'recurrence_parent_id');
    }

    public function recurrenceChild(): HasOne
    {
        return $this->hasOne(self::class, 'recurrence_parent_id');
    }

    public function scopeVisibleToAdmin(Builder $query): Builder
    {
        return $query;
    }

    public function scopeVisibleToAgent(Builder $query, Agent $agent): Builder
    {
        return $query->where(function (Builder $inner) use ($agent) {
            $inner->where(function (Builder $owned) use ($agent) {
                $owned->where('created_by_type', Agent::class)
                    ->where('created_by_id', $agent->id);
            })->orWhere('assigned_agent_id', $agent->id)
                ->orWhereIn('visibility_scope', [
                    self::VISIBILITY_ADMIN_AGENTS,
                    self::VISIBILITY_EVERYONE,
                ]);
        });
    }

    public function scopeVisibleToWorker(Builder $query, Worker $worker): Builder
    {
        return $query->where(function (Builder $inner) use ($worker) {
            $inner->where(function (Builder $owned) use ($worker) {
                $owned->where('created_by_type', Worker::class)
                    ->where('created_by_id', $worker->id);
            })->orWhere('assigned_worker_id', $worker->id)
                ->orWhereIn('visibility_scope', [
                    self::VISIBILITY_ADMIN_WORKERS,
                    self::VISIBILITY_EVERYONE,
                ]);
        });
    }

    public function scopeManageableByAgent(Builder $query, Agent $agent): Builder
    {
        return $query->where(function (Builder $inner) use ($agent) {
            $inner->where(function (Builder $owned) use ($agent) {
                $owned->where('created_by_type', Agent::class)
                    ->where('created_by_id', $agent->id);
            })->orWhere('assigned_agent_id', $agent->id);
        });
    }

    public function scopeManageableByWorker(Builder $query, Worker $worker): Builder
    {
        return $query->where(function (Builder $inner) use ($worker) {
            $inner->where(function (Builder $owned) use ($worker) {
                $owned->where('created_by_type', Worker::class)
                    ->where('created_by_id', $worker->id);
            })->orWhere('assigned_worker_id', $worker->id);
        });
    }

    public function canBeViewedByAgent(Agent $agent): bool
    {
        return $this->isOwnedBy($agent)
            || (int) $this->assigned_agent_id === (int) $agent->id
            || in_array($this->visibility_scope, [self::VISIBILITY_ADMIN_AGENTS, self::VISIBILITY_EVERYONE], true);
    }

    public function canBeViewedByWorker(Worker $worker): bool
    {
        return $this->isOwnedBy($worker)
            || (int) $this->assigned_worker_id === (int) $worker->id
            || in_array($this->visibility_scope, [self::VISIBILITY_ADMIN_WORKERS, self::VISIBILITY_EVERYONE], true);
    }

    public function canBeManagedByAgent(Agent $agent): bool
    {
        return $this->isOwnedBy($agent) || (int) $this->assigned_agent_id === (int) $agent->id;
    }

    public function canBeManagedByWorker(Worker $worker): bool
    {
        return $this->isOwnedBy($worker) || (int) $this->assigned_worker_id === (int) $worker->id;
    }

    public static function displayTimezone(): string
    {
        return (string) config('app.display_timezone', 'Europe/Rome');
    }

    public static function parseDisplayDateTime(string|CarbonInterface|null $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        $dateTime = $value instanceof CarbonInterface
            ? Carbon::instance($value)
            : Carbon::parse($value, static::displayTimezone());

        return $dateTime->setTimezone((string) config('app.timezone', 'UTC'));
    }

    public static function displayDayStartAsStorage(string $date): Carbon
    {
        return Carbon::parse($date, static::displayTimezone())
            ->startOfDay()
            ->setTimezone((string) config('app.timezone', 'UTC'));
    }

    public static function displayDayEndAsStorage(string $date): Carbon
    {
        return Carbon::parse($date, static::displayTimezone())
            ->endOfDay()
            ->setTimezone((string) config('app.timezone', 'UTC'));
    }

    public function scheduledAtLocal(): ?Carbon
    {
        return $this->toDisplayTimezone($this->scheduled_at);
    }

    public function dueAtLocal(): ?Carbon
    {
        return $this->toDisplayTimezone($this->due_at);
    }

    public function scheduledAtForDisplay(string $format = 'd/m/Y H:i'): ?string
    {
        return $this->scheduledAtLocal()?->format($format);
    }

    public function dueAtForDisplay(string $format = 'd/m/Y H:i'): ?string
    {
        return $this->dueAtLocal()?->format($format);
    }

    public function scheduledAtForFormValue(): ?string
    {
        return $this->scheduledAtLocal()?->format('Y-m-d\TH:i');
    }

    public function dueAtForFormValue(): ?string
    {
        return $this->dueAtLocal()?->format('Y-m-d\TH:i');
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function repeats(): bool
    {
        return $this->recurrence_frequency !== null
            && $this->recurrence_frequency !== self::RECURRENCE_NONE;
    }

    public function nextOccurrenceScheduledAt(): ?Carbon
    {
        return $this->shiftRecurrenceDate($this->scheduled_at);
    }

    public function nextOccurrenceDueAt(): ?Carbon
    {
        return $this->shiftRecurrenceDate($this->due_at);
    }

    public function isOverdue(): bool
    {
        if (!$this->isOpen()) {
            return false;
        }

        $reference = $this->dueAtLocal() ?: $this->scheduledAtLocal();

        return $reference !== null && $reference->lessThan($this->displayNow());
    }

    public function isToday(): bool
    {
        $scheduledAt = $this->scheduledAtLocal();

        return $scheduledAt !== null && $scheduledAt->isSameDay($this->displayNow());
    }

    public function isUpcomingSoon(): bool
    {
        $scheduledAt = $this->scheduledAtLocal();

        if (!$this->isOpen() || !$scheduledAt) {
            return false;
        }

        $now = $this->displayNow();

        return !$scheduledAt->lessThan($now) && $scheduledAt->diffInHours($now) <= 24;
    }

    public function urgencyKey(): string
    {
        if ($this->status === self::STATUS_COMPLETED) {
            return 'completed';
        }

        if ($this->status === self::STATUS_CANCELLED) {
            return 'cancelled';
        }

        if ($this->isOverdue()) {
            return 'overdue';
        }

        if ($this->isToday()) {
            return 'today';
        }

        if ($this->isUpcomingSoon()) {
            return 'soon';
        }

        return 'planned';
    }

    public function urgencyLabel(): string
    {
        return match ($this->urgencyKey()) {
            'completed' => 'Completato',
            'cancelled' => 'Annullato',
            'overdue' => 'Scaduto',
            'today' => 'Oggi',
            'soon' => 'Imminente',
            default => 'Pianificato',
        };
    }

    public function urgencyBadgeClass(): string
    {
        return match ($this->urgencyKey()) {
            'completed' => 'text-bg-success',
            'cancelled' => 'text-bg-dark',
            'overdue' => 'text-bg-danger',
            'today' => 'text-bg-warning',
            'soon' => 'text-bg-info',
            default => 'text-bg-light',
        };
    }

    public function timeContextLabel(): string
    {
        $scheduledAt = $this->scheduledAtLocal();

        if (!$scheduledAt) {
            return 'Data non definita';
        }

        $now = $this->displayNow();

        if ($this->status === self::STATUS_COMPLETED || $this->status === self::STATUS_CANCELLED) {
            return $scheduledAt->format('d/m/Y H:i');
        }

        if ($scheduledAt->lessThan($now)) {
            return 'Era previsto per ' . $scheduledAt->format('d/m H:i');
        }

        return 'Tra ' . $scheduledAt->diffForHumans($now, [
            'parts' => 2,
            'short' => true,
            'syntax' => \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW,
        ]);
    }

    public function isOwnedBy(?EloquentModel $actor): bool
    {
        if (!$actor) {
            return false;
        }

        return $this->created_by_type === $actor->getMorphClass()
            && (int) $this->created_by_id === (int) $actor->getKey();
    }

    public function markCreatedBy(EloquentModel $actor): void
    {
        $this->created_by_type = $actor->getMorphClass();
        $this->created_by_id = $actor->getKey();
        $this->markUpdatedBy($actor);
    }

    public function markUpdatedBy(EloquentModel $actor): void
    {
        $this->updated_by_type = $actor->getMorphClass();
        $this->updated_by_id = $actor->getKey();
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return self::STATUS_BADGE_CLASSES[$this->status] ?? 'text-bg-light';
    }

    public function getVisibilityLabelAttribute(): string
    {
        return self::VISIBILITY_LABELS[$this->visibility_scope] ?? $this->visibility_scope;
    }

    public function getRecurrenceLabelAttribute(): string
    {
        return self::RECURRENCE_LABELS[$this->recurrence_frequency] ?? self::RECURRENCE_LABELS[self::RECURRENCE_NONE];
    }

    public function getCustomerDisplayNameAttribute(): ?string
    {
        return $this->customer?->company_name ?: $this->customer_name;
    }

    public function getReminderOffsetsAttribute(): array
    {
        return $this->reminders->pluck('offset_minutes')->map(fn ($value) => (int) $value)->all();
    }

    protected function toDisplayTimezone(?CarbonInterface $value): ?Carbon
    {
        if (!$value) {
            return null;
        }

        return Carbon::instance($value)->setTimezone(static::displayTimezone());
    }

    protected function shiftRecurrenceDate(string|CarbonInterface|null $value): ?Carbon
    {
        if (!$this->repeats() || !$value) {
            return null;
        }

        $date = $value instanceof CarbonInterface
            ? Carbon::instance($value)
            : Carbon::parse($value, (string) config('app.timezone', 'UTC'));

        return match ($this->recurrence_frequency) {
            self::RECURRENCE_DAILY => $date->addDay(),
            self::RECURRENCE_WEEKLY => $date->addWeek(),
            self::RECURRENCE_MONTHLY => $date->addMonthNoOverflow(),
            self::RECURRENCE_YEARLY => $date->addYearNoOverflow(),
            default => null,
        };
    }

    protected function displayNow(): Carbon
    {
        return now(static::displayTimezone());
    }
}
