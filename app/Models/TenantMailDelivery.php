<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantMailDelivery extends Model
{
    protected $fillable = [
        'tenant_id', 'kind', 'subject_id', 'identity', 'recipient', 'pending_recipient', 'status', 'sent_at',
    ];

    protected $hidden = ['recipient', 'pending_recipient'];

    protected $casts = ['sent_at' => 'datetime'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
