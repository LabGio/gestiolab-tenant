<?php

namespace App\Console\Commands;

use App\Models\SupplierUnmatchedProduct;
use Illuminate\Console\Command;

class ProductsCheckUnmatched extends Command
{
    protected $signature = 'products:check-unmatched {--supplier= : Filter by supplier id} {--limit=200 : Max rows to show}';

    protected $description = 'Mostra descrizioni prodotti (da fatture passive) senza match, con conteggio occorrenze';

    public function handle(): int
    {
        $supplierId = $this->option('supplier');
        $limit = (int) $this->option('limit');
        $limit = $limit > 0 ? $limit : 200;

        $query = SupplierUnmatchedProduct::query()
            ->select(['supplier_id', 'description', 'occurrences', 'last_seen_at']);

        if (is_string($supplierId) && $supplierId !== '') {
            if (!ctype_digit($supplierId)) {
                $this->error('Opzione --supplier deve essere un intero');
                return self::FAILURE;
            }
            $query->where('supplier_id', (int) $supplierId);
        }

        $rows = $query
            ->orderByDesc('occurrences')
            ->orderByDesc('last_seen_at')
            ->limit($limit)
            ->get();

        if ($rows->isEmpty()) {
            $this->info('Nessun prodotto non matched trovato.');
            return self::SUCCESS;
        }

        $this->table(
            ['Supplier', 'Descrizione', 'Occorrenze', 'Ultima volta'],
            $rows->map(function ($r) {
                return [
                    $r->supplier_id,
                    $r->description,
                    $r->occurrences,
                    optional($r->last_seen_at)->format('Y-m-d H:i:s') ?? '',
                ];
            })->all()
        );

        return self::SUCCESS;
    }
}
