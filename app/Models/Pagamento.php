<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Pagamento extends Model
{
    use HasFactory;

    protected $table = 'pagamenti';

    protected $fillable = [
        'company_setting_id',
        'received_invoice_id',
        'invoice_id',
        'prima_nota_id',
        'data_pagamento',
        'importo',
        'metodo',
        'strumento',
        'riferimento',
        'note',
        'meta',
    ];

    protected $casts = [
        'data_pagamento' => 'date',
        'importo' => 'decimal:2',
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

    public function primaNota(): BelongsTo
    {
        return $this->belongsTo(PrimaNota::class, 'prima_nota_id');
    }

    public function scadenze(): BelongsToMany
    {
        return $this->belongsToMany(Scadenza::class, 'pagamento_scadenza')
            ->withPivot(['importo_allocato'])
            ->withTimestamps();
    }
}
