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
use App\Services\FinancialDashboardService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(FinancialDashboardService $financialDashboard): View
    {
        $now = now();
        $monthStart = $now->copy()->startOfMonth();
        $yearStart = $now->copy()->startOfYear();

        $accounting = [];
        if (app(\App\Services\TenantFeatures::class)->enabled('accounting')) {
            $accounting = $financialDashboard->summarize($monthStart, $yearStart, $now);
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

            'fatturapa_pending_notifications' => FatturapaNotification::visibleToBusiness()->pending()->count(),
            'received_invoices_pending' => ReceivedInvoice::received()->count(),
            'received_invoices_total' => ReceivedInvoice::count(),
        ];

        if (app(\App\Services\TenantFeatures::class)->enabled('sales_agents')) {
            $stats['sales_cases_open'] = SalesCase::query()
                ->whereIn('status', SalesCase::openStatuses())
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

        $pendingNotifications = FatturapaNotification::visibleToBusiness()->pending()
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

        if (app(\App\Services\TenantFeatures::class)->enabled('agenda')) {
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
