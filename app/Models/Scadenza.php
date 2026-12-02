<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Scadenza extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'scadenze';

    protected $fillable = [
        'tenant_id',
        'company_setting_id',
        'received_invoice_id',
        'invoice_id',
        'prima_nota_id',
        'data_scadenza',
        'importo',
        'importo_pagato',
        'stato',
        'descrizione',
        'meta',
    ];

    protected $casts = [
        'data_scadenza' => 'date',
        'importo' => 'decimal:2',
        'importo_pagato' => 'decimal:2',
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

    public function pagamenti(): BelongsToMany
    {
        return $this->belongsToMany(Pagamento::class, 'pagamento_scadenza')
            ->withPivotValue('tenant_id', app(\App\Services\TenantContext::class)->current()->getKey())
            ->withPivot(['importo_allocato'])
            ->withTimestamps();
    }

    public function getResiduoAttribute(): float
    {
        $residuo = (float) $this->importo - (float) $this->importo_pagato;
        return max(0.0, round($residuo, 2));
    }
}
