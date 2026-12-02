<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReceivedInvoiceLine extends Model
{
    use HasFactory, BelongsToTenant;

    public const MATCH_STRATEGY_NONE = 'none';
    public const MATCH_STRATEGY_SUPPLIER_CODE_ALIAS = 'supplier_code_alias';
    public const MATCH_STRATEGY_PRODUCT_SKU = 'product_sku';
    public const MATCH_STRATEGY_PRODUCT_BARCODE = 'product_barcode';
    public const MATCH_STRATEGY_SUPPLIER_DESCRIPTION_ALIAS = 'supplier_description_alias';
    public const MATCH_STRATEGY_FUZZY_SUGGESTION = 'fuzzy_suggestion';
    public const MATCH_STRATEGY_MANUAL_CONFIRMED = 'manual_confirmed';
    public const MATCH_STRATEGY_MANUAL_NEW_PRODUCT = 'manual_new_product';
    public const MATCH_STRATEGY_MANUAL_UNASSIGNED = 'manual_unassigned';

    protected $table = 'received_invoice_lines';

    protected $fillable = [
        'tenant_id',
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
        'match_strategy',
        'match_confidence',
        'match_explanation',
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
        'match_confidence' => 'decimal:2',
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
