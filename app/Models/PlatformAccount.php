<?php

namespace App\Models;

use App\Models\Concerns\HasGlobalAccountEmail;
use App\Notifications\PlatformResetPassword;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Permission\Traits\HasRoles;

class PlatformAccount extends Authenticatable
{
    use HasRoles, Notifiable, HasGlobalAccountEmail;

    public const ROLE_ADMIN = 'platform_admin';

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

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new PlatformResetPassword($token));
    }
}
