<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantDocumentNumbering extends Model
{
    public const STARTS = [
        'invoice_start' => 'Fatture',
        'credit_note_start' => 'Note di credito',
        'ddt_start' => 'DDT',
        'quote_start' => 'Preventivi',
        'order_start' => 'Ordini',
    ];

    protected $table = 'tenant_document_numbering';

    protected $primaryKey = 'tenant_id';

    public $incrementing = false;

    protected $fillable = [
        'start_year',
        'invoice_start',
        'credit_note_start',
        'ddt_start',
        'quote_start',
        'order_start',
    ];

    protected function casts(): array
    {
        return array_fill_keys($this->fillable, 'integer');
    }
}
