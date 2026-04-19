<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conto extends Model
{
    use HasFactory;

    protected $table = 'conti';

    protected $fillable = [
        'piano_dei_conti_id',
        'parent_id',
        'code',
        'name',
        'description',
        'type',
        'level',
        'system_key',
        'default_codice_iva_id',
        'is_postable',
        'is_active',
    ];

    protected $casts = [
        'level' => 'integer',
        'is_postable' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function pianoDeiConti(): BelongsTo
    {
        return $this->belongsTo(PianoDeiConti::class, 'piano_dei_conti_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(static::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(static::class, 'parent_id');
    }

    public function movimenti(): HasMany
    {
        return $this->hasMany(MovimentoContabile::class, 'conto_id');
    }

    public function defaultCodiceIva(): BelongsTo
    {
        return $this->belongsTo(CodiceIva::class, 'default_codice_iva_id');
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
