<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class PlatformAccount extends Authenticatable
{
    use HasRoles, Notifiable;

    public const ROLE_ADMIN = 'platform_admin';
    public const ROLE_SUPPORT_SUPER = 'platform_support_super';

    protected string $guard_name = 'platform';

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}
