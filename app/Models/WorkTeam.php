<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkTeam extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function workers(): BelongsToMany
    {
        return $this->belongsToMany(Worker::class, 'work_team_worker')
            ->withTimestamps();
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class, 'team_id');
    }
}
