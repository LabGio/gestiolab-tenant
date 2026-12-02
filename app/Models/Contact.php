<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contact extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'contacts';
    protected $primaryKey = 'contact_id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = [
        'tenant_id',
        'subject_id',
        'customer_id',
        'contact_type',
        'first_name',
        'last_name',
        'email',
        'phone',
        'mobile',
        'position',
        'is_default',
        'notes',
    ];

    public function getSubjectIdAttribute(): ?int
    {
        return isset($this->attributes['customer_id']) ? (int) $this->attributes['customer_id'] : null;
    }

    public function setSubjectIdAttribute($value): void
    {
        $this->attributes['customer_id'] = $value;
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'customer_id', 'id');
    }

    public function customer(): BelongsTo
    {
        return $this->subject();
    }
}
