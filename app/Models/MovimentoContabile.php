<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MovimentoContabile extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'movimenti_contabili';

    public const SEZIONE_DARE = 'dare';
    public const SEZIONE_AVERE = 'avere';

    protected $fillable = [
        'tenant_id',
        'prima_nota_id',
        'conto_id',
        'codice_iva_id',
        'sezione',
        'importo',
        'aliquota_iva',
        'imponibile',
        'iva',
        'descrizione',
        'meta',
    ];

    protected $casts = [
        'importo' => 'decimal:2',
        'aliquota_iva' => 'decimal:2',
        'imponibile' => 'decimal:2',
        'iva' => 'decimal:2',
        'meta' => 'array',
    ];

    public function primaNota(): BelongsTo
    {
        return $this->belongsTo(PrimaNota::class, 'prima_nota_id');
    }

    public function conto(): BelongsTo
    {
        return $this->belongsTo(Conto::class, 'conto_id');
    }

    public function codiceIva(): BelongsTo
    {
        return $this->belongsTo(CodiceIva::class, 'codice_iva_id');
    }
}
