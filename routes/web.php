<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\DdtController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\QuoteToOrderController;
use App\Http\Controllers\CompanySettingController;
use App\Http\Controllers\FatturapaController;
use App\Http\Controllers\PassiveInvoiceController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\CustomerSubscriptionController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\ProductSerialController;
use App\Http\Controllers\ReceivedInvoiceSerialController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Route per la homepage che restituisce la vista di benvenuto (protetta)
Route::get('/', function () {
    if (!Auth::check()) {
        return redirect()->route('login')->with('error', 'Devi effettuare il login per accedere a questa pagina.');
    }
    return view('welcome');
});

// Authentication routes
Route::get('login', function (Request $request) {
    if ($request->session()->has('url.intended')) {
        $request->session()->flash('warning', 'Devi effettuare il login per accedere a questa pagina.');
    }
    return view('auth.login');
})->name('login')->middleware('guest');
Route::post('login', [AuthController::class, 'login'])->middleware('guest');

// Raggruppiamo qui tutte le rotte protette usando il middleware di auth standard
Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    Route::resource('customers', CustomerController::class);
    Route::patch('customers/{customer}/restore', [CustomerController::class, 'restore'])->name('customers.restore');

    Route::resource('products', ProductController::class);
    Route::patch('products/{product}/restore', [ProductController::class, 'restore'])->name('products.restore');

    Route::post('products/{product}/serials', [ProductSerialController::class, 'store'])->name('products.serials.store');
    Route::patch('products/{product}/serials/{serial}', [ProductSerialController::class, 'update'])->name('products.serials.update');
    Route::delete('products/{product}/serials/{serial}', [ProductSerialController::class, 'destroy'])->name('products.serials.destroy');

    Route::resource('product-categories', \App\Http\Controllers\ProductCategoryController::class);

    // Abbonamenti e Ticket (monte ore)
    Route::resource('subscriptions', SubscriptionController::class);
    Route::resource('customer-subscriptions', CustomerSubscriptionController::class);
    Route::post('customer-subscriptions/{customerSubscription}/invoice', [CustomerSubscriptionController::class, 'createInvoice'])->name('customer-subscriptions.invoice.store');
    Route::resource('tickets', TicketController::class);
    Route::post('tickets/{ticket}/work-logs', [TicketController::class, 'storeWorkLog'])->name('tickets.work-logs.store');
    Route::post('tickets/{ticket}/invoice', [TicketController::class, 'createInvoice'])->name('tickets.invoice.store');
    Route::post('tickets/{ticket}/close-and-invoice', [TicketController::class, 'closeAndCreateInvoice'])->name('tickets.close_and_invoice');

    // Debug endpoint (solo in locale) per diagnosticare problemi di redirect/DB.
    Route::get('/_debug/db', function (Request $request) {
        abort_unless(app()->environment('local'), 404);

        $default = config('database.default');
        $conn = config("database.connections.{$default}");

        $dbName = null;
        try {
            $dbName = DB::connection($default)->getDatabaseName();
        } catch (Throwable $e) {
            $dbName = null;
        }

        return response()->json([
            'app' => [
                'env' => app()->environment(),
                'url' => config('app.url'),
                'base_path' => base_path(),
            ],
            'request' => [
                'full_url' => $request->fullUrl(),
                'host' => $request->getHost(),
            ],
            'db' => [
                'default' => $default,
                'database_from_connection' => $dbName,
                'config' => [
                    'url' => $conn['url'] ?? null,
                    'host' => $conn['host'] ?? null,
                    'port' => $conn['port'] ?? null,
                    'database' => $conn['database'] ?? null,
                    'username' => $conn['username'] ?? null,
                ],
                'env' => [
                    'DB_URL' => env('DB_URL'),
                    'DB_HOST' => env('DB_HOST'),
                    'DB_DATABASE' => env('DB_DATABASE'),
                    'DB_USERNAME' => env('DB_USERNAME'),
                ],
            ],
            'tickets' => [
                'count' => \App\Models\Ticket::count(),
                'min_id' => \App\Models\Ticket::min('id'),
                'max_id' => \App\Models\Ticket::max('id'),
                'last_10_ids' => \App\Models\Ticket::orderByDesc('id')->limit(10)->pluck('id')->all(),
            ],
        ]);
    })->name('debug.db');

    // Addresses and customer contacts
    Route::resource('addresses', \App\Http\Controllers\AddressController::class);
    Route::resource('customer_contacts', \App\Http\Controllers\CustomerContactController::class);

    // API per province/comuni/CAP usate dalle view (solo autenticati)
    Route::get('locations/provinces/{countryCode}', [\App\Http\Controllers\LocationController::class, 'provinces'])->name('locations.provinces');
    Route::get('locations/cities/{provinceCode}', [\App\Http\Controllers\LocationController::class, 'cities'])->name('locations.cities');
    Route::get('locations/postal-codes/{cityId}', [\App\Http\Controllers\LocationController::class, 'postalCodes'])->name('locations.postalCodes');

    Route::resource('orders', OrderController::class);
    // Stampa PDF per un singolo ordine
    Route::get('orders/{order}/pdf', [OrderController::class, 'pdf'])->name('orders.pdf');
    Route::post('orders/{order}/ddts', [OrderController::class, 'storeDdt'])->name('orders.ddts.store');
    Route::post('orders/{order}/invoices', [OrderController::class, 'storeInvoice'])->name('orders.invoices.store');

    // Quotes (Preventivi)
    Route::resource('quotes', QuoteController::class);
    Route::get('quotes/{quote}/pdf', [QuoteController::class, 'pdf'])->name('quotes.pdf');

    // DDT (Documenti di Trasporto)
    Route::get('ddts/customer-shipping-addresses', [DdtController::class, 'customerShippingAddresses'])->name('ddts.customer_shipping_addresses');
    Route::resource('ddts', DdtController::class);
    Route::post('ddts/from-orders', [DdtController::class, 'storeFromOrders'])->name('ddts.from_orders');
    Route::get('ddts/{ddt}/pdf', [DdtController::class, 'pdf'])->name('ddts.pdf');

    // Fatture (Invoices)
    // IMPORTANT: custom routes must stay BEFORE resource to avoid being caught by invoices.show
    Route::get('invoices/create2', [\App\Http\Controllers\InvoiceController::class, 'create2'])->name('invoices.create2');
    Route::get('invoices/customer-shipping-addresses', [\App\Http\Controllers\InvoiceController::class, 'customerShippingAddresses'])->name('invoices.customer_shipping_addresses');
    Route::resource('invoices', \App\Http\Controllers\InvoiceController::class);
    Route::post('invoices/from-ddts', [\App\Http\Controllers\InvoiceController::class, 'storeFromDdts'])->name('invoices.from_ddts');
    Route::get('invoices/{invoice}/pdf', [\App\Http\Controllers\InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::get('invoices/{invoice}/xml', [\App\Http\Controllers\InvoiceController::class, 'generateXml'])->name('invoices.generate_xml');

    // FatturaPA - Gestione dell'invio delle fatture
    Route::prefix('fatturapa')->name('fatturapa.')->group(function () {
        Route::get('/', [FatturapaController::class, 'dashboard'])->name('dashboard');
        Route::get('list', [FatturapaController::class, 'list'])->name('list');

        // Invio fatture
        Route::get('send/{invoice}', [FatturapaController::class, 'sendForm'])->name('send-form');
        Route::post('send/{invoice}', [FatturapaController::class, 'send'])->name('send');
        Route::get('show/{invoice}', [FatturapaController::class, 'show'])->name('show');
        Route::post('check-status/{invoice}', [FatturapaController::class, 'checkStatus'])->name('check-status');

        // Download
        Route::get('{invoice}/download-xml', [FatturapaController::class, 'downloadXml'])->name('download-xml');
        Route::get('{invoice}/download-receipt', [FatturapaController::class, 'downloadReceipt'])->name('download-receipt');

        // Notifiche
        Route::get('notifications', [FatturapaController::class, 'notifications'])->name('notifications');
        Route::get('notifications/{notification}', [FatturapaController::class, 'notificationDetail'])->name('notification-detail');
    });

    // Fatturazione Passiva - Ricezione fatture
    Route::prefix('passive-invoices')->name('passive-invoices.')->group(function () {
        Route::get('/', [PassiveInvoiceController::class, 'dashboard'])->name('dashboard');
        Route::get('list', [PassiveInvoiceController::class, 'index'])->name('index');
        Route::get('{invoice}', [PassiveInvoiceController::class, 'show'])->name('show');
        Route::get('{invoice}/download-xml', [PassiveInvoiceController::class, 'downloadXml'])->name('download-xml');

        Route::post('{invoice}/serials', [ReceivedInvoiceSerialController::class, 'store'])->name('serials.store');
        Route::delete('{invoice}/serials/{serial}', [ReceivedInvoiceSerialController::class, 'destroy'])->name('serials.destroy');

        // Azioni di gestione
        Route::post('download-all', [PassiveInvoiceController::class, 'downloadAll'])->name('download-all');
        Route::post('process-all', [PassiveInvoiceController::class, 'processAll'])->name('process-all');
        Route::post('{invoice}/process', [PassiveInvoiceController::class, 'process'])->name('process');
        Route::post('{invoice}/archive', [PassiveInvoiceController::class, 'archive'])->name('archive');
        Route::post('archive-all', [PassiveInvoiceController::class, 'archiveAll'])->name('archive-all');
        Route::post('{invoice}/link-customer', [PassiveInvoiceController::class, 'linkCustomer'])->name('link-customer');

        // Statistiche
        Route::get('statistics', [PassiveInvoiceController::class, 'statistics'])->name('statistics');
    });

    // Company Settings (Dati Aziendali)
    Route::get('company', [CompanySettingController::class, 'index'])->name('company.index')->middleware('role:admin');
    Route::get('company/edit', [CompanySettingController::class, 'edit'])->name('company.edit')->middleware('role:admin');
    Route::put('company', [CompanySettingController::class, 'update'])->name('company.update')->middleware('role:admin');

    // Company Addresses
    Route::get('company/addresses/create', [CompanySettingController::class, 'createAddress'])->name('company.addresses.create');
    Route::post('company/addresses', [CompanySettingController::class, 'storeAddress'])->name('company.addresses.store');
    Route::get('company/addresses/{address}/edit', [CompanySettingController::class, 'editAddress'])->name('company.addresses.edit');
    Route::put('company/addresses/{address}', [CompanySettingController::class, 'updateAddress'])->name('company.addresses.update');
    Route::delete('company/addresses/{address}', [CompanySettingController::class, 'destroyAddress'])->name('company.addresses.destroy');
    Route::post('company/addresses/{address}/default', [CompanySettingController::class, 'setDefaultAddress'])->name('company.addresses.default');

    // Profilo utente
    Route::get('profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');

    // Gestione utenti (solo admin)
    Route::resource('users', UserController::class)
        ->except(['show'])
        ->middleware('role:admin');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('statistiche', [StatisticsController::class, 'index'])->name('statistics.index')->middleware('role:admin');

    Route::get('audit-logs', [AuditLogController::class, 'index'])->name('audit.index')->middleware('role:admin');
    Route::get('audit-logs/detailed', [AuditLogController::class, 'detailed'])->name('audit.detailed')->middleware('role:admin');
    Route::delete('audit-logs', [AuditLogController::class, 'destroyAll'])->name('audit.destroy_all')->middleware('role:admin');
});

