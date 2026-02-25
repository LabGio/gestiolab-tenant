<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Subject
{
    protected static function booted(): void
    {
        static::addGlobalScope('supplier_role', function ($query) {
            $query->where('is_supplier', true);
        });

        static::creating(function (self $model) {
            $model->is_supplier = true;
        });
    }

    public function receivedInvoices(): HasMany
    {
        return $this->hasMany(ReceivedInvoice::class);
    }
}
