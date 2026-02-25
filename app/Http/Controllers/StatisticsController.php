<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Ddt;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\ReceivedInvoice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StatisticsController extends Controller
{
    public function index(Request $request): View
    {
        $now = now();

        $fromInput = (string) $request->query('from', '');
        $toInput = (string) $request->query('to', '');

        $rangeStart = $now->copy()->startOfMonth();
        $rangeEnd = $now->copy()->endOfMonth();

        $parseDateInput = function (string $value, bool $endOfDay = false) use ($now) {
            $value = trim($value);
            if ($value === '') {
                return null;
            }

            foreach (['Y-m-d', 'd/m/Y'] as $format) {
                try {
                    $dt = $now->copy()->createFromFormat($format, $value);
                    return $endOfDay ? $dt->endOfDay() : $dt->startOfDay();
                } catch (\Throwable $e) {
                    // try next
                }
            }

            // last resort
            $dt = $now->copy()->parse($value);
            return $endOfDay ? $dt->endOfDay() : $dt->startOfDay();
        };

        try {
            $parsedFrom = $parseDateInput($fromInput, false);
            $parsedTo = $parseDateInput($toInput, true);

            if ($parsedFrom) {
                $rangeStart = $parsedFrom;
            }
            if ($parsedTo) {
                $rangeEnd = $parsedTo;
            }
        } catch (\Throwable $e) {
            // fallback to current month
            $rangeStart = $now->copy()->startOfMonth();
            $rangeEnd = $now->copy()->endOfMonth();
        }

        if ($rangeStart->gt($rangeEnd)) {
            [$rangeStart, $rangeEnd] = [$rangeEnd->copy()->startOfDay(), $rangeStart->copy()->endOfDay()];
        }

        $periodLabel = $rangeStart->format('d/m/Y') . ' - ' . $rangeEnd->format('d/m/Y');

        $driver = DB::connection()->getDriverName();
        $monthKeySql = function (string $column) use ($driver): string {
            if ($driver === 'sqlite') {
                return "strftime('%Y-%m', $column)";
            }

            return "DATE_FORMAT($column, '%Y-%m')";
        };

        $totals = [
            'customers' => Customer::query()->count(),
            'products' => Product::query()->count(),
            'quotes' => Quote::query()->count(),
            'orders' => Order::query()->count(),
            'ddts' => Ddt::query()->count(),
            'invoices' => Invoice::query()->count(),
            'received_invoices' => ReceivedInvoice::query()->count(),
        ];

        $period = [
            'orders_count' => Order::query()->whereBetween('order_date', [$rangeStart, $rangeEnd])->count(),
            'orders_total' => (float) Order::query()->whereBetween('order_date', [$rangeStart, $rangeEnd])->sum('total'),
            'ddts_count' => Ddt::query()->whereBetween('ddt_date', [$rangeStart, $rangeEnd])->count(),
            'ddts_total' => (float) Ddt::query()->whereBetween('ddt_date', [$rangeStart, $rangeEnd])->sum('total'),
            'invoices_count' => Invoice::query()->whereBetween('invoice_date', [$rangeStart, $rangeEnd])->count(),
            'invoices_total' => (float) Invoice::query()->whereBetween('invoice_date', [$rangeStart, $rangeEnd])->sum('total'),
            'received_invoices_count' => ReceivedInvoice::query()
                ->whereNotNull('invoice_date')
                ->whereBetween('invoice_date', [$rangeStart, $rangeEnd])
                ->count(),
            'received_invoices_total' => (float) ReceivedInvoice::query()
                ->whereNotNull('invoice_date')
                ->whereBetween('invoice_date', [$rangeStart, $rangeEnd])
                ->sum('total'),
        ];

        $ordersByStatus = Order::query()
            ->whereBetween('order_date', [$rangeStart, $rangeEnd])
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        $ddtsByStatus = Ddt::query()
            ->whereBetween('ddt_date', [$rangeStart, $rangeEnd])
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        $invoicesByStatus = Invoice::query()
            ->whereBetween('invoice_date', [$rangeStart, $rangeEnd])
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        $quotesByStatus = Quote::query()
            ->whereBetween('quote_date', [$rangeStart, $rangeEnd])
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        $receivedInvoicesByStatus = ReceivedInvoice::query()
            ->whereNotNull('invoice_date')
            ->whereBetween('invoice_date', [$rangeStart, $rangeEnd])
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->orderBy('status')
            ->get();

        $ordersMonthlyRaw = Order::query()
            ->whereBetween('order_date', [$rangeStart, $rangeEnd])
            ->selectRaw($monthKeySql('order_date') . ' as month_key')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(total) as total_sum')
            ->groupBy('month_key')
            ->orderBy('month_key')
            ->get()
            ->keyBy('month_key');

        $invoicesMonthlyRaw = Invoice::query()
            ->whereBetween('invoice_date', [$rangeStart, $rangeEnd])
            ->selectRaw($monthKeySql('invoice_date') . ' as month_key')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(total) as total_sum')
            ->groupBy('month_key')
            ->orderBy('month_key')
            ->get()
            ->keyBy('month_key');

        $receivedInvoicesMonthlyRaw = ReceivedInvoice::query()
            ->whereNotNull('invoice_date')
            ->whereBetween('invoice_date', [$rangeStart, $rangeEnd])
            ->selectRaw($monthKeySql('invoice_date') . ' as month_key')
            ->selectRaw('COUNT(*) as count')
            ->selectRaw('SUM(total) as total_sum')
            ->groupBy('month_key')
            ->orderBy('month_key')
            ->get()
            ->keyBy('month_key');

        $monthlySeries = [];
        $cursor = $rangeStart->copy()->startOfMonth();
        $endCursor = $rangeEnd->copy()->startOfMonth();
        while ($cursor->lte($endCursor)) {
            $key = $cursor->format('Y-m');

            $ordersRow = $ordersMonthlyRaw->get($key);
            $invoicesRow = $invoicesMonthlyRaw->get($key);
            $receivedInvoicesRow = $receivedInvoicesMonthlyRaw->get($key);

            $monthlySeries[] = [
                'label' => $cursor->copy()->locale('it')->translatedFormat('F Y'),
                'orders_count' => (int) ($ordersRow?->count ?? 0),
                'orders_total' => (float) ($ordersRow?->total_sum ?? 0),
                'invoices_count' => (int) ($invoicesRow?->count ?? 0),
                'invoices_total' => (float) ($invoicesRow?->total_sum ?? 0),
                'received_invoices_count' => (int) ($receivedInvoicesRow?->count ?? 0),
                'received_invoices_total' => (float) ($receivedInvoicesRow?->total_sum ?? 0),
            ];

            $cursor->addMonth();
        }

        $topCustomers = Invoice::query()
            ->join('subjects as customers', 'customers.id', '=', 'invoices.customer_id')
            ->whereBetween('invoices.invoice_date', [$rangeStart, $rangeEnd])
            ->select('customers.id as customer_id', 'customers.company_name')
            ->selectRaw('COUNT(invoices.id) as invoices_count')
            ->selectRaw('SUM(invoices.total) as total_sum')
            ->groupBy('customers.id', 'customers.company_name')
            ->orderByDesc('total_sum')
            ->limit(5)
            ->get();

        return view('statistics.index', [
            'totals' => $totals,
            'period' => $period,
            'ordersByStatus' => $ordersByStatus,
            'ddtsByStatus' => $ddtsByStatus,
            'invoicesByStatus' => $invoicesByStatus,
            'quotesByStatus' => $quotesByStatus,
            'receivedInvoicesByStatus' => $receivedInvoicesByStatus,
            'monthlySeries' => $monthlySeries,
            'topCustomers' => $topCustomers,
            'periodLabel' => $periodLabel,
            'fromValue' => $rangeStart->toDateString(),
            'toValue' => $rangeEnd->toDateString(),
        ]);
    }
}
