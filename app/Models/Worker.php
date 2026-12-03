<?php

namespace App\Models;

use App\Models\Concerns\ScopesTenantAccounts;
use App\Models\Concerns\HasGlobalAccountEmail;
use App\Notifications\WorkerResetPassword;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Worker extends Authenticatable
{
    use HasFactory, ScopesTenantAccounts, HasGlobalAccountEmail;
    use Notifiable;

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected $casts = [
        'password' => 'hashed',
        'is_active' => 'boolean',
        'last_login_at' => 'datetime',
    ];

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new WorkerResetPassword($token));
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(WorkTeam::class, 'work_team_worker')
            ->withPivotValue('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())
            ->withTimestamps();
    }

    public function workOrders(): BelongsToMany
    {
        return $this->belongsToMany(WorkOrder::class, 'work_order_worker')
            ->withPivotValue('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())
            ->withTimestamps();
    }

    public function timeEntries(): HasMany
    {
        return $this->hasMany(WorkOrderTimeEntry::class);
    }
}
