<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceivedInvoiceLine extends Model
{
    use HasFactory;

    protected $table = 'received_invoice_lines';

    protected $fillable = [
        'received_invoice_id',
        'source_hash',
        'line_no',
        'descrizione',
        'quantita',
        'unita_misura',
        'prezzo_unitario',
        'imponibile',
        'aliquota_iva',
        'natura_iva',
        'product_code_type',
        'product_code',
        'product_id',
        'conto_id',
        'codice_iva_id',
        'accounting_mode',
        'inventory_enabled',
        'inventory_mode',
        'inventory_qty',
        'meta',
    ];

    protected $casts = [
        'quantita' => 'decimal:3',
        'prezzo_unitario' => 'decimal:8',
        'imponibile' => 'decimal:2',
        'aliquota_iva' => 'decimal:2',
        'inventory_enabled' => 'boolean',
        'inventory_qty' => 'decimal:3',
        'meta' => 'array',
    ];

    public function receivedInvoice(): BelongsTo
    {
        return $this->belongsTo(ReceivedInvoice::class, 'received_invoice_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function conto(): BelongsTo
    {
        return $this->belongsTo(Conto::class);
    }

    public function codiceIva(): BelongsTo
    {
        return $this->belongsTo(CodiceIva::class, 'codice_iva_id');
    }

    public function isNoProduct(): bool
    {
        return data_get($this->meta, 'product_match.source') === 'no_product';
    }

}
