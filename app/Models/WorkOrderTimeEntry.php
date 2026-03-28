<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderTimeEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'work_order_id',
        'worker_id',
        'started_at',
        'ended_at',
        'minutes',
        'included_minutes',
        'extra_minutes',
        'deferred_minutes',
        'note',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'minutes' => 'integer',
        'included_minutes' => 'integer',
        'extra_minutes' => 'integer',
        'deferred_minutes' => 'integer',
    ];

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
    }
}
