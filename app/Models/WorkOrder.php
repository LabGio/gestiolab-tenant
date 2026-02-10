<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class WorkOrder extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_SIGNED = 'signed';

    protected $fillable = [
        'ddt_id',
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

    public function ddt(): BelongsTo
    {
        return $this->belongsTo(Ddt::class);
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
}
