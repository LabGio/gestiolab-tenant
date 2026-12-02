<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $table = 'audit_logs';

    protected $fillable = [
        'tenant_id',
        'created_at',
        'level',
        'message',
        'channel',
        'actor_type',
        'actor_id',
        'actor_email',
        'model_type',
        'model_id',
        'ip',
        'request_id',
        'context',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'context' => 'array',
    ];
}
