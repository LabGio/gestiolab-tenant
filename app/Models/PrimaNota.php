<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PrimaNota extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'prima_note';

    protected $fillable = [
        'tenant_id',
        'company_setting_id',
        'received_invoice_id',
        'invoice_id',
        'data_registrazione',
        'tipo',
        'stato',
        'descrizione',
        'imponibile',
        'iva',
        'totale',
        'controparte_nome',
        'controparte_piva',
        'meta',
    ];

    protected $casts = [
        'data_registrazione' => 'date',
        'imponibile' => 'decimal:2',
        'iva' => 'decimal:2',
        'totale' => 'decimal:2',
        'meta' => 'array',
    ];

    public function companySetting(): BelongsTo
    {
        return $this->belongsTo(CompanySetting::class);
    }

    public function receivedInvoice(): BelongsTo
    {
        return $this->belongsTo(ReceivedInvoice::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function movimenti(): HasMany
    {
        return $this->hasMany(MovimentoContabile::class, 'prima_nota_id');
    }

    public function scadenze(): HasMany
    {
        return $this->hasMany(Scadenza::class, 'prima_nota_id');
    }

    public function pagamenti(): HasMany
    {
        return $this->hasMany(Pagamento::class, 'prima_nota_id');
    }
}
