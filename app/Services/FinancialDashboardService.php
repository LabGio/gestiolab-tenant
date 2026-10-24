<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Pagamento;
use App\Models\ReceivedInvoice;
use App\Models\Scadenza;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class FinancialDashboardService
{
    public function summarize(CarbonInterface $monthStart, CarbonInterface $yearStart, CarbonInterface $today): array
    {
        $monthRange = [$monthStart->toDateString(), $today->toDateString()];
        $yearRange = [$yearStart->toDateString(), $today->toDateString()];

        $issued = fn (array $range) => (float) Invoice::query()
            ->whereBetween('invoice_date', $range)
            ->where('status', '!=', 'draft')
            ->sum('total');

        $received = fn (array $range) => (float) ReceivedInvoice::query()
            ->whereBetween('invoice_date', $range)
            ->sum('total');

        $cashIn = fn (array $range) => (float) Pagamento::query()
            ->whereNotNull('invoice_id')
            ->whereBetween('data_pagamento', $range)
            ->sum('importo');

        $cashOut = fn (array $range) => (float) Pagamento::query()
            ->whereNotNull('received_invoice_id')
            ->whereBetween('data_pagamento', $range)
            ->sum('importo');

        return [
            'mtd' => [
                'revenue' => $issued($monthRange),
                'cash_in' => $cashIn($monthRange),
                'expenses' => $received($monthRange),
                'cash_out' => $cashOut($monthRange),
            ],
            'ytd' => [
                'revenue' => $issued($yearRange),
                'cash_in' => $cashIn($yearRange),
                'expenses' => $received($yearRange),
                'cash_out' => $cashOut($yearRange),
            ],
            'open' => [
                'receivables' => $this->openScheduleBalance(fn (Builder $query) => $query->whereNotNull('invoice_id')),
                'overdue_receivables' => $this->openScheduleBalance(
                    fn (Builder $query) => $query->whereNotNull('invoice_id')->whereDate('data_scadenza', '<', $today->toDateString())
                ),
                'payables' => $this->openScheduleBalance(fn (Builder $query) => $query->whereNotNull('received_invoice_id')),
                'overdue_payables' => $this->openScheduleBalance(
                    fn (Builder $query) => $query->whereNotNull('received_invoice_id')->whereDate('data_scadenza', '<', $today->toDateString())
                ),
                'draft_count' => Invoice::query()->where('status', 'draft')->count(),
                'sent_count' => Invoice::query()->where('status', 'sent')->count(),
            ],
        ];
    }

    private function openScheduleBalance(callable $constraints): float
    {
        $query = Scadenza::query()
            ->whereIn('stato', ['open', 'partial'])
            ->whereRaw('importo > importo_pagato');

        $constraints($query);

        return (float) $query->sum(DB::raw(
            'CASE WHEN importo > importo_pagato THEN importo - importo_pagato ELSE 0 END'
        ));
    }
}
