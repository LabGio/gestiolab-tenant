<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Ddt;
use App\Models\FatturapaNotification;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quote;
use App\Models\ReceivedInvoice;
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

        $recentReceivedInvoices = ReceivedInvoice::with('customer')
            ->latest('received_at')
            ->limit(5)
            ->get();

        return view('dashboard', compact(
            'stats',
            'recentOrders',
            'recentInvoices',
            'recentQuotes',
            'pendingNotifications',
            'recentReceivedInvoices'
        ));
    }
}
