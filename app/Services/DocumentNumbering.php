<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantDocumentNumbering;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class DocumentNumbering
{
    private const TYPES = [
        'invoice' => ['invoice_start', 'FAT'],
        'credit_note' => ['credit_note_start', 'NC'],
        'ddt' => ['ddt_start', 'DDT'],
        'quote' => ['quote_start', 'QUO'],
        'order' => ['order_start', 'ORD'],
    ];

    /**
     * The callback must persist the document on the same connection.
     */
    public function issue(string $type, int $year, Closure $persist): mixed
    {
        if (!isset(self::TYPES[$type]) || $year < 1 || $year > 9999) {
            throw new InvalidArgumentException('Tipo o anno di numerazione non valido.');
        }

        $tenantId = app(TenantContext::class)->current()->getKey();
        [$startColumn, $prefix] = self::TYPES[$type];

        return DB::transaction(function () use ($tenantId, $type, $year, $persist, $startColumn, $prefix) {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
            $settings = TenantDocumentNumbering::query()->find($tenantId);
            if (!$settings) {
                throw new LogicException('Numerazione aziendale non configurata.');
            }

            $scope = [
                'tenant_id' => $tenantId,
                'document_type' => $type,
                'document_year' => $year,
                'series' => 'default',
            ];
            $counter = DB::table('document_counters')->where($scope)->first();
            if (!$counter) {
                $next = $year === $settings->start_year ? $settings->getAttribute($startColumn) : 1;
                if (!is_int($next) || $next < 1) {
                    throw new LogicException('Valore iniziale della numerazione non valido.');
                }
                DB::table('document_counters')->insert($scope + ['next_number' => $next]);
            } else {
                $next = (int) $counter->next_number;
            }

            DB::table('document_counters')->where($scope)->update(['next_number' => $next + 1]);

            return $persist(sprintf('%s%d-%06d', $prefix, $year, $next));
        });
    }
}
