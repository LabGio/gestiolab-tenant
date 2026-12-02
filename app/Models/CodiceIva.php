<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CodiceIva extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'codici_iva';

    protected $fillable = [
        'tenant_id',
        'code',
        'description',
        'rate',
        'nature',
        'scope',
        'special_rule',
        'conto_iva_debito_id',
        'conto_iva_credito_id',
        'conto_vendite_id',
        'conto_acquisti_id',
        'conto_indetraibile_id',
        'detraibilita_percent',
        'is_active',
    ];

    protected $casts = [
        'rate' => 'decimal:2',
        'detraibilita_percent' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public const SCOPE_SALE = 'sale';
    public const SCOPE_PURCHASE = 'purchase';
    public const SCOPE_BOTH = 'both';

    public const SPECIAL_RULE_ORDINARY = 'ordinary';
    public const SPECIAL_RULE_SPLIT_PAYMENT = 'split_payment';
    public const SPECIAL_RULE_REVERSE_CHARGE = 'reverse_charge';

    public function contoIvaDebito(): BelongsTo
    {
        return $this->belongsTo(Conto::class, 'conto_iva_debito_id');
    }

    public function contoIvaCredito(): BelongsTo
    {
        return $this->belongsTo(Conto::class, 'conto_iva_credito_id');
    }

    public function contoVendite(): BelongsTo
    {
        return $this->belongsTo(Conto::class, 'conto_vendite_id');
    }

    public function contoAcquisti(): BelongsTo
    {
        return $this->belongsTo(Conto::class, 'conto_acquisti_id');
    }

    public function contoIndetraibile(): BelongsTo
    {
        return $this->belongsTo(Conto::class, 'conto_indetraibile_id');
    }

    public function contiPredefiniti(): HasMany
    {
        return $this->hasMany(Conto::class, 'default_codice_iva_id');
    }

    public function movimenti(): HasMany
    {
        return $this->hasMany(MovimentoContabile::class, 'codice_iva_id');
    }
}
