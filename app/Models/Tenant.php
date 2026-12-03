<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Tenant extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::created(function (self $tenant): void {
            $defaults = [
                'ddt_goods_appearances' => ['Scatole', 'Pallet', 'Sfuso'],
                'ddt_transportation_methods' => ['Mittente', 'Vettore', 'Destinatario'],
                'ddt_freight_types' => ['Franco', 'Assegnato', 'Contrassegno'],
                'ddt_reasons' => ['Vendita', 'Conto visione', 'Reso', 'Conto lavorazione'],
            ];
            $now = now();
            foreach ($defaults as $table => $names) {
                $rows = [];
                foreach ($names as $index => $name) {
                    $rows[] = [
                        'tenant_id' => $tenant->getKey(),
                        'name' => $name,
                        'sort_order' => $index + 1,
                        'is_active' => true,
                        'is_default' => $index === 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                $tenant->getConnection()->table($table)->insert($rows);
            }
        });
    }

    public function save(array $options = []): bool
    {
        if ($this->exists) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(fn () => parent::save($options));
    }

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'name',
        'status',
    ];

    public function featureSettings(): HasOne
    {
        return $this->hasOne(TenantFeature::class);
    }

    public function documentNumbering(): HasOne
    {
        return $this->hasOne(TenantDocumentNumbering::class);
    }

    public function assistanceSettings(): HasOne
    {
        return $this->hasOne(TenantAssistanceSettings::class);
    }

    public function fatturapaSettings(): HasOne
    {
        return $this->hasOne(TenantFatturapaSettings::class);
    }
}
