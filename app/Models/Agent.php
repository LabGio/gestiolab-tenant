<?php

namespace App\Models;

use App\Models\Concerns\ScopesTenantAccounts;
use App\Models\Concerns\HasGlobalAccountEmail;
use App\Notifications\AgentResetPassword;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Agent extends Authenticatable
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
        'phone',
        'notes',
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
        $this->notify(new AgentResetPassword($token));
    }

    public function salesCases(): HasMany
    {
        return $this->hasMany(SalesCase::class);
    }
}
