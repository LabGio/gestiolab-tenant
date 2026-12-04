<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Models\SupplierUnmatchedProduct;
use Illuminate\Console\Command;

class ProductsCheckUnmatched extends Command
{
    use RunsForTenant;

    protected $signature = 'products:check-unmatched {--tenant= : ID azienda} {--supplier= : Filter by supplier id} {--status=open : Filter by review status} {--limit=200 : Max rows to show}';

    protected $description = 'Mostra descrizioni prodotti (da fatture passive) senza match, con conteggio occorrenze';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        return $this->runForTenant(null, fn (): int => $this->checkUnmatched());
    }

    private function checkUnmatched(): int
    {
        $supplierId = $this->option('supplier');
        $status = trim((string) $this->option('status'));
        $limit = (int) $this->option('limit');
        $limit = $limit > 0 ? $limit : 200;

        $query = SupplierUnmatchedProduct::query()
            ->select(['supplier_id', 'description', 'status', 'occurrences', 'last_seen_at']);

        if (is_string($supplierId) && $supplierId !== '') {
            if (!ctype_digit($supplierId)) {
                $this->error('Opzione --supplier deve essere un intero');
                return self::FAILURE;
            }
            $query->where('supplier_id', (int) $supplierId);
        }

        if ($status !== '') {
            $query->where('status', $status);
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
            ['Supplier', 'Descrizione', 'Stato', 'Occorrenze', 'Ultima volta'],
            $rows->map(function ($r) {
                return [
                    $r->supplier_id,
                    $r->description,
                    $r->status,
                    $r->occurrences,
                    optional($r->last_seen_at)->format('Y-m-d H:i:s') ?? '',
                ];
            })->all()
        );

        return self::SUCCESS;
    }
}
