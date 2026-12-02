<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conto extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'conti';

    protected $fillable = [
        'tenant_id',
        'piano_dei_conti_id',
        'parent_id',
        'code',
        'name',
        'description',
        'type',
        'level',
        'system_key',
        'default_codice_iva_id',
        'deducibilita_percentuale',
        'is_postable',
        'is_active',
    ];

    protected $casts = [
        'level' => 'integer',
        'deducibilita_percentuale' => 'decimal:2',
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

    public function getMastroCodeAttribute(): ?string
    {
        $code = preg_replace('/\D/', '', (string) $this->code);

        if (strlen($code) < 2) {
            return null;
        }

        return substr($code, 0, 2);
    }

    public function getContoCodeAttribute(): ?string
    {
        $code = preg_replace('/\D/', '', (string) $this->code);

        if (strlen($code) < 5) {
            return null;
        }

        return substr($code, 2, 3);
    }

    public function getSottocontoCodeAttribute(): ?string
    {
        $code = preg_replace('/\D/', '', (string) $this->code);

        if (strlen($code) < 10) {
            return null;
        }

        return substr($code, 5, 5);
    }

    public function getFormattedCodeAttribute(): string
    {
        $code = preg_replace('/\D/', '', (string) $this->code);

        if (strlen($code) === 2) {
            return $code;
        }

        if (strlen($code) === 5) {
            return sprintf('%s.%02d', substr($code, 0, 2), (int) substr($code, 2, 3));
        }

        if (strlen($code) !== 10) {
            return (string) $this->code;
        }

        return sprintf('%s.%02d.%s', substr($code, 0, 2), (int) substr($code, 2, 3), substr($code, 5, 5));
    }
}
