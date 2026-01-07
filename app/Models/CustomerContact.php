<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerContact extends Model
{
    use HasFactory;

    protected $primaryKey = 'contact_id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = [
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

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }
}
