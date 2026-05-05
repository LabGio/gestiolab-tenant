<?php

namespace App\Http\Controllers;

use App\Models\AgendaItem;
use App\Models\Customer;
use App\Models\Ddt;
use App\Models\FatturapaNotification;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\ReceivedInvoice;
use App\Models\SalesCase;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(): View
    {
        $now = now();
        $monthStart = $now->copy()->startOfMonth();
        $yearStart = $now->copy()->startOfYear();

        $accounting = [];
        if (config('features.accounting')) {
            // Contabilita' base (MTD/YTD): usa solo i dati disponibili (totali fatture e fatture passive).
            // Nota: non esistono scadenze/pagamenti dettagliati, quindi la distinzione avviene tramite `status`.
            $monthRange = [$monthStart->toDateString(), $now->toDateString()];
            $yearRange = [$yearStart->toDateString(), $now->toDateString()];

            $revenueMonth = (float) Invoice::query()
                ->whereBetween('invoice_date', $monthRange)
                ->where('status', '!=', 'draft')
                ->sum('total');

            $cashInMonth = (float) Invoice::query()
                ->whereBetween('invoice_date', $monthRange)
                ->where('status', 'paid')
                ->sum('total');

            $receivablesOpen = (float) Invoice::query()
                ->where('status', 'sent')
                ->sum('total');

            $expensesMonth = (float) ReceivedInvoice::query()
                ->whereBetween('invoice_date', $monthRange)
                ->sum('total');

            $revenueYear = (float) Invoice::query()
                ->whereBetween('invoice_date', $yearRange)
                ->where('status', '!=', 'draft')
                ->sum('total');

            $expensesYear = (float) ReceivedInvoice::query()
                ->whereBetween('invoice_date', $yearRange)
                ->sum('total');

            $accounting = [
                'mtd' => [
                    'revenue' => $revenueMonth,
                    'cash_in' => $cashInMonth,
                    'expenses' => $expensesMonth,
                    'profit' => $revenueMonth - $expensesMonth,
                ],
                'ytd' => [
                    'revenue' => $revenueYear,
                    'expenses' => $expensesYear,
                    'profit' => $revenueYear - $expensesYear,
                ],
                'open' => [
                    'receivables' => $receivablesOpen,
                    'draft_count' => Invoice::where('status', 'draft')->count(),
                    'sent_count' => Invoice::where('status', 'sent')->count(),
                ],
            ];
        }

        $stats = [
            'customers' => Customer::count(),
            'products' => Product::count(),
            'quotes' => Quote::count(),
            'orders' => Order::count(),
            'ddts' => Ddt::count(),
            'invoices' => Invoice::count(),

            'orders_open' => Order::whereIn('status', ['new', 'pending', 'processing'])->count(),
            'invoices_paid' => Invoice::where('status', 'paid')->count(),

            'orders_month' => Order::where('order_date', '>=', $monthStart)->count(),
            'invoices_month' => Invoice::where('invoice_date', '>=', $monthStart)->count(),

            'fatturapa_pending_notifications' => FatturapaNotification::pending()->count(),
            'received_invoices_pending' => ReceivedInvoice::received()->count(),
            'received_invoices_total' => ReceivedInvoice::count(),
        ];

        if (config('features.sales_agents')) {
            $stats['sales_cases_open'] = SalesCase::query()
                ->whereIn('status', [
                    SalesCase::STATUS_PENDING,
                    SalesCase::STATUS_ACCEPTED,
                    SalesCase::STATUS_IN_PROGRESS,
                    SalesCase::STATUS_ON_HOLD,
                ])
                ->count();
            $stats['sales_cases_won_month'] = SalesCase::query()
                ->where('status', SalesCase::STATUS_WON)
                ->where('last_outcome_at', '>=', $monthStart)
                ->count();
        }

        $recentOrders = Order::with('customer')
            ->orderByDesc('order_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $recentInvoices = Invoice::with('customer')
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $recentQuotes = Quote::with('customer')
            ->orderByDesc('quote_date')
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        $pendingNotifications = FatturapaNotification::pending()
            ->latest('received_at')
            ->limit(5)
            ->with('invoice')
            ->get();

        $recentReceivedInvoices = ReceivedInvoice::query()
            ->latest('received_at')
            ->limit(5)
            ->get();

        $agendaSnapshot = [
            'summary' => null,
            'items' => collect(),
        ];

        if (config('features.agenda')) {
            $todayStart = AgendaItem::displayDayStartAsStorage($now->copy()->setTimezone(AgendaItem::displayTimezone())->toDateString());
            $todayEnd = AgendaItem::displayDayEndAsStorage($now->copy()->setTimezone(AgendaItem::displayTimezone())->toDateString());

            $agendaItems = AgendaItem::query()
                ->with(['customer'])
                ->where('status', AgendaItem::STATUS_OPEN)
                ->where('scheduled_at', '<=', now()->addDays(7))
                ->orderBy('scheduled_at')
                ->limit(6)
                ->get();

            $agendaSnapshot = [
                'summary' => [
                    'open' => AgendaItem::query()->where('status', AgendaItem::STATUS_OPEN)->count(),
                    'today' => AgendaItem::query()->where('status', AgendaItem::STATUS_OPEN)->whereBetween('scheduled_at', [$todayStart, $todayEnd])->count(),
                    'overdue' => AgendaItem::query()->where('status', AgendaItem::STATUS_OPEN)->where(function ($query) use ($now) {
                        $query->where('due_at', '<', $now)
                            ->orWhere(function ($inner) use ($now) {
                                $inner->whereNull('due_at')
                                    ->where('scheduled_at', '<', $now);
                            });
                    })->count(),
                ],
                'items' => $agendaItems,
            ];
        }

        return view('dashboard', compact(
            'stats',
            'accounting',
            'recentOrders',
            'recentInvoices',
            'recentQuotes',
            'pendingNotifications',
            'recentReceivedInvoices',
            'agendaSnapshot'
        ));
    }
}
