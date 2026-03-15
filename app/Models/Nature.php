<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Nature extends Model
{
    use HasFactory;

    protected $table = 'nature';

    public $timestamps = false;

    protected $fillable = [
        'nome',
        'rif_legge',
    ];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'nature_id');
    }
}
