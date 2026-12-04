<?php

namespace App\Console\Commands;

use App\Console\Concerns\RunsForTenant;
use App\Models\ReceivedInvoiceLine;
use App\Services\ProductMatchingService;
use Illuminate\Console\Command;

class ProductsBackfillSupplierCodeAliases extends Command
{
    use RunsForTenant;

    protected $signature = 'products:backfill-supplier-code-aliases
        {--tenant= : ID azienda}
        {--supplier= : Filter by supplier id}
        {--limit=0 : Max lines to inspect}
        {--dry-run : Show what would be created without saving}';

    protected $description = 'Crea alias codice fornitore->prodotto leggendo lo storico delle righe fatture passive gia associate';

    public function handle(): int
    {
        app(\App\Support\TenantTransitionLock::class)->checkBusinessOperation();
        return $this->runForTenant(null, fn (): int => $this->backfill(app(ProductMatchingService::class)));
    }

    private function backfill(ProductMatchingService $matcher): int
    {
        $supplierFilter = $this->option('supplier');
        $limit = max(0, (int) $this->option('limit'));
        $dryRun = (bool) $this->option('dry-run');

        if (is_string($supplierFilter) && $supplierFilter !== '' && !ctype_digit($supplierFilter)) {
            $this->error('Opzione --supplier deve essere un intero');

            return self::FAILURE;
        }

        $query = ReceivedInvoiceLine::query()
            ->with(['receivedInvoice:id,supplier_id', 'product:id'])
            ->whereNotNull('product_id')
            ->whereHas('receivedInvoice', function ($builder) use ($supplierFilter) {
                $builder->whereNotNull('supplier_id');

                if (is_string($supplierFilter) && $supplierFilter !== '') {
                    $builder->where('supplier_id', (int) $supplierFilter);
                }
            })
            ->orderBy('id');

        $inspected = 0;
        $created = 0;
        $skipped = 0;

        foreach ($query->lazyById(200) as $line) {
            if ($limit > 0 && $inspected >= $limit) {
                break;
            }

            $inspected++;

            $supplierId = (int) ($line->receivedInvoice?->supplier_id ?? 0);
            $productId = (int) ($line->product_id ?? 0);
            $codes = $matcher->extractExternalCodesForLine($line);

            if ($supplierId <= 0 || $productId <= 0 || empty($codes)) {
                $skipped++;
                continue;
            }

            foreach ($codes as $code) {
                if (!$dryRun) {
                    $matcher->confirmCodeMatch(
                        $supplierId,
                        (string) ($code['type'] ?? ''),
                        (string) ($code['value'] ?? ''),
                        $productId,
                        'backfill',
                    );
                }

                $created++;
            }
        }

        $mode = $dryRun ? 'DRY-RUN' : 'COMPLETATO';
        $this->info($mode . ': righe ispezionate ' . $inspected . ', alias codice trattati ' . $created . ', righe saltate ' . $skipped . '.');

        return self::SUCCESS;
    }
}
