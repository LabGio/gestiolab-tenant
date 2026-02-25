<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Address extends Model
{
    use HasFactory;

    protected $primaryKey = 'address_id';
    protected $keyType = 'int';
    public $incrementing = true;

    protected $fillable = [
        'customer_id',
        'address_type',
        'is_default',
        'recipient_name',
        'street',
        'street_number',
        'additional_info',
        'zip_code',
        'city',
        'province',
        'country_code',
        'is_foreign_address',
        'notes',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'customer_id', 'id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'customer_id', 'id');
    }
}
