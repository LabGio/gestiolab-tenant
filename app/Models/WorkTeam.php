<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkTeam extends Model
{
    use HasFactory, BelongsToTenant;

    protected $fillable = [
        'tenant_id',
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
            ->withPivotValue('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())
            ->withTimestamps();
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class, 'team_id');
    }
}
