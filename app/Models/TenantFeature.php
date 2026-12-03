<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TenantFeature extends Model
{
    protected $primaryKey = 'tenant_id';

    public $incrementing = false;

    protected $fillable = [
        'ddt_from_invoice',
        'workorder',
        'assistance',
        'accounting',
        'fatturapa_send',
        'third_party',
        'sales_agents',
        'agenda',
    ];

    protected function casts(): array
    {
        return array_fill_keys($this->fillable, 'boolean');
    }
}
