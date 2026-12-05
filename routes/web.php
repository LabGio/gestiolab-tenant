<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\SubjectController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\DdtController;
use App\Http\Controllers\DdtOptionController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\QuoteToOrderController;
use App\Http\Controllers\CompanySettingController;
use App\Http\Controllers\FatturapaController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\PassiveInvoiceController;
use App\Http\Controllers\StatisticsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\CustomerSubscriptionController;
use App\Http\Controllers\TicketController;
use App\Http\Controllers\ProductSerialController;
use App\Http\Controllers\ReceivedInvoiceSerialController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\CreditNoteController;
use App\Http\Controllers\FatturapaCreditNoteController;
use App\Http\Controllers\WorkOrderController;
use App\Http\Controllers\AgentAuthController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AgentPortalAgendaController;
use App\Http\Controllers\AgentPortalQuoteController;
use App\Http\Controllers\AgentPortalSalesCaseController;
use App\Http\Controllers\AgendaItemController;
use App\Http\Controllers\SalesCaseController;
use App\Http\Controllers\WorkerAuthController;
use App\Http\Controllers\WorkerPortalAgendaController;
use App\Http\Controllers\WorkerPortalDdtController;
use App\Http\Controllers\WorkerPortalWorkOrderController;
use App\Http\Controllers\WorkerController;
use App\Http\Controllers\PlatformTenantController;
use App\Http\Middleware\EnsureActivePlatformAccount;
use App\Http\Controllers\WorkTeamController;
use App\Http\Controllers\AdvanceInvoiceController;
use App\Http\Controllers\InboundDdtController;
use App\Http\Controllers\ProcessingTypeController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\ThirdPartyController;
use App\Http\Controllers\ThirdPartyPriceListController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

use App\Http\Controllers\Accounting\AccountingDashboardController;
use App\Http\Controllers\Accounting\CodiceIvaController;
use App\Http\Controllers\Accounting\PrimaNotaController;
use App\Http\Controllers\Accounting\ScadenzaController;
use App\Http\Controllers\Accounting\PagamentoController;
use App\Http\Controllers\Accounting\PianoDeiContiController;
use App\Http\Controllers\Accounting\ContoController;

// Route per la homepage che restituisce la vista di benvenuto (protetta)
Route::get('/', function () {
    if (!Auth::check()) {
        return redirect()->route('login')->with('error', 'Devi effettuare il login per accedere a questa pagina.');
    }
    return view('welcome');
})->middleware('tenant:web,allow-guest');

// Authentication routes
Route::get('login', function (Request $request) {
    if ($request->session()->has('url.intended')) {
        $request->session()->flash('warning', 'Devi effettuare il login per accedere a questa pagina.');
    }
    return view('auth.login');
})->name('login')->middleware('guest:web');
Route::post('login', [AuthController::class, 'login'])->middleware('guest:web');

Route::post('platform/logout', [PlatformTenantController::class, 'logout'])
    ->name('platform.logout')->middleware('auth:platform');
Route::prefix('platform')->name('platform.')->middleware(['auth:platform', EnsureActivePlatformAccount::class])->group(function () {
    Route::get('/', [PlatformTenantController::class, 'index'])->name('index');
    Route::post('audit/failure/acknowledge', [PlatformTenantController::class, 'acknowledgeAuditFailure'])->name('audit.failure.acknowledge');
    Route::post('mail/{delivery}/resolve', [PlatformTenantController::class, 'resolveMail'])->name('mail.resolve');
    Route::post('automation/{schedule}/resolve', [PlatformTenantController::class, 'resolveAutomation'])
        ->whereNumber('schedule')->name('automation.resolve');
    Route::post('missed-reminders/{reminder}/acknowledge', [PlatformTenantController::class, 'acknowledgeMissedReminder'])
        ->whereNumber('reminder')->name('reminders.acknowledge');
    Route::post('tenants', [PlatformTenantController::class, 'store'])->name('tenants.store');
    Route::get('tenants/{tenant}', [PlatformTenantController::class, 'show'])->name('tenants.show');
    Route::put('tenants/{tenant}/status', [PlatformTenantController::class, 'updateStatus'])->name('tenants.status.update');
    Route::put('tenants/{tenant}/features', [PlatformTenantController::class, 'updateFeatures'])->name('tenants.features.update');
    Route::put('tenants/{tenant}/assistance', [PlatformTenantController::class, 'updateAssistance'])->name('tenants.assistance.update');
    Route::put('tenants/{tenant}/fatturapa', [PlatformTenantController::class, 'updateFatturapa'])->name('tenants.fatturapa.update');
    Route::put('tenants/{tenant}/fatturapa/key', [PlatformTenantController::class, 'updateFatturapaKey'])->name('tenants.fatturapa.key.update');
    Route::delete('tenants/{tenant}/fatturapa/key', [PlatformTenantController::class, 'destroyFatturapaKey'])->name('tenants.fatturapa.key.destroy');
    Route::get('audit', [PlatformTenantController::class, 'audit'])->name('audit');
    Route::get('fatturapa/unmatched', [PlatformTenantController::class, 'fatturapaUnmatched'])->name('fatturapa.unmatched');
});

$registerCronRoutes = static function (string $prefix): void {
    Route::prefix($prefix)->name('cron.')->group(function () {
        Route::match(['GET', 'POST'], 'schedule', ['App\Http\Controllers\CronController', 'schedule'])->name('schedule');
        Route::match(['GET', 'POST'], 'queue-worker', ['App\Http\Controllers\CronController', 'queueWorker'])->name('queue-worker');
        Route::match(['GET', 'POST'], 'fatturapa', ['App\Http\Controllers\CronController', 'fatturapa'])->name('fatturapa');
    });
};

$registerCronRoutes('cron');

$cronBasePath = trim((string) config('cron.base_path', ''), '/');
if ($cronBasePath !== '') {
    $registerCronRoutes($cronBasePath . '/cron');
}

Route::get('company-logo/{filename}', function (string $filename) {
    if (!preg_match('/\A(?:tenant-[1-9][0-9]*\/)?[^\/\\\\]+\z/', $filename)
        || in_array(basename($filename), ['.', '..'], true)) {
        abort(404);
    }
    $path = 'company-logos/' . $filename;
    $disk = \Illuminate\Support\Facades\Storage::disk('public');

    if (!$disk->exists($path)) {
        abort(404);
    }

    return response()->file($disk->path($path), [
        'Cache-Control' => 'public, max-age=31536000',
    ]);
})->where('filename', '.*')->name('company.logo');

// Fallback per servire i file del disco "public" (storage/app/public) quando il
// symlink public/storage non è disponibile (es. deploy via FTP su hosting come
// Aruba, dove non è possibile eseguire "php artisan storage:link" da remoto).
// Se il symlink esiste, Apache/.htaccess serve il file reale e questa rotta non
// viene nemmeno raggiunta.
Route::get('storage/{path}', function (string $path) {
    $disk = \Illuminate\Support\Facades\Storage::disk('public');

    if (str_contains($path, '..') || !$disk->exists($path)) {
        abort(404);
    }

    $fullPath = $disk->path($path);

    return response()->file($fullPath, [
        'Content-Type' => \Illuminate\Support\Facades\File::mimeType($fullPath) ?: 'application/octet-stream',
        'Cache-Control' => 'public, max-age=31536000',
    ]);
})->where('path', '.*')->name('storage.local');

// Password reset (guest)
Route::get('forgot-password', [PasswordResetController::class, 'create'])->name('password.request')->middleware('guest');
Route::post('forgot-password', [PasswordResetController::class, 'store'])->name('password.email')->middleware('guest');
Route::get('reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset')->middleware('guest');
Route::post('reset-password', [PasswordResetController::class, 'update'])->name('password.update')->middleware('guest');

// Worker portal (operai): login, ore, firma (mobile)
Route::prefix('wo')->name('wo.')->group(function () {
        Route::get('login', fn () => redirect()->route('login'))->name('login')->middleware('guest:worker');
        Route::post('login', [AuthController::class, 'login'])->name('login.submit')->middleware('guest:worker');

        Route::post('logout', [WorkerAuthController::class, 'logout'])->name('logout')->middleware('auth:worker');

        Route::middleware(['auth:worker', 'tenant:worker', 'feature:workorder'])->group(function () {
            Route::get('/', function () {
                return redirect()->route(app(\App\Services\TenantFeatures::class)->enabled('agenda') ? 'wo.agenda.index' : 'wo.work-orders.index');
            })->name('home');

            Route::middleware('feature:agenda')->group(function () {
                Route::get('agenda', [WorkerPortalAgendaController::class, 'index'])->name('agenda.index');
                Route::get('agenda/create', [WorkerPortalAgendaController::class, 'create'])->name('agenda.create');
                Route::post('agenda', [WorkerPortalAgendaController::class, 'store'])->name('agenda.store');
                Route::get('agenda/{agendaItem}/edit', [WorkerPortalAgendaController::class, 'edit'])->name('agenda.edit');
                Route::put('agenda/{agendaItem}', [WorkerPortalAgendaController::class, 'update'])->name('agenda.update');
            });

            Route::get('work-orders/{workOrder}/ddts', [WorkerPortalDdtController::class, 'index'])->name('work-orders.ddts.index');
            Route::get('work-orders/{workOrder}/ddts/create', [WorkerPortalDdtController::class, 'create'])->name('work-orders.ddts.create');
            Route::post('work-orders/{workOrder}/ddts', [WorkerPortalDdtController::class, 'store'])->name('work-orders.ddts.store');
            Route::get('work-orders/{workOrder}/ddts/{ddt}/edit', [WorkerPortalDdtController::class, 'edit'])->name('work-orders.ddts.edit');
            Route::put('work-orders/{workOrder}/ddts/{ddt}', [WorkerPortalDdtController::class, 'update'])->name('work-orders.ddts.update');
            Route::delete('work-orders/{workOrder}/ddts/{ddt}', [WorkerPortalDdtController::class, 'destroy'])->name('work-orders.ddts.destroy');
            Route::get('work-orders/{workOrder}/ddts/{ddt}/pdf', [WorkerPortalDdtController::class, 'pdf'])->name('work-orders.ddts.pdf');
            Route::get('work-orders/{workOrder}/ddts/{ddt}/signature', [WorkerPortalDdtController::class, 'signatureForm'])->name('work-orders.ddts.signature');
            Route::post('work-orders/{workOrder}/ddts/{ddt}/signature', [WorkerPortalDdtController::class, 'storeSignature'])->name('work-orders.ddts.signature.store');
            Route::get('work-orders/{workOrder}/ddts/{ddt}/signature-image', [WorkerPortalDdtController::class, 'showSignatureImage'])->name('work-orders.ddts.signature-image');

            Route::get('work-orders', [WorkerPortalWorkOrderController::class, 'index'])->name('work-orders.index');
            Route::get('work-orders/{workOrder}', [WorkerPortalWorkOrderController::class, 'show'])->name('work-orders.show');
            Route::get('work-orders/{workOrder}/pdf', [WorkerPortalWorkOrderController::class, 'pdf'])->name('work-orders.pdf');
            Route::get('work-orders/{workOrder}/time/{timeEntry}/pdf', [WorkerPortalWorkOrderController::class, 'timeEntryPdf'])->name('work-orders.time.pdf');
            Route::post('work-orders/{workOrder}/time/{timeEntry}/send-pdf-email', [WorkerPortalWorkOrderController::class, 'sendTimeEntryPdfEmail'])->name('work-orders.time.send_pdf_email');
            Route::patch('work-orders/{workOrder}/status', [WorkerPortalWorkOrderController::class, 'updateStatus'])->name('work-orders.status.update');
            Route::post('work-orders/{workOrder}/reopen', [WorkerPortalWorkOrderController::class, 'reopen'])->name('work-orders.reopen');
            Route::post('work-orders/{workOrder}/time', [WorkerPortalWorkOrderController::class, 'storeTime'])->name('work-orders.time.store');
            Route::patch('work-orders/{workOrder}/time/{timeEntry}', [WorkerPortalWorkOrderController::class, 'updateTime'])->name('work-orders.time.update');
            Route::delete('work-orders/{workOrder}/time/{timeEntry}', [WorkerPortalWorkOrderController::class, 'destroyTime'])->name('work-orders.time.destroy');
            Route::get('work-orders/{workOrder}/signature', [WorkerPortalWorkOrderController::class, 'signatureForm'])->name('work-orders.signature');
            Route::post('work-orders/{workOrder}/signature', [WorkerPortalWorkOrderController::class, 'storeSignature'])->name('work-orders.signature.store');
            Route::get('work-orders/{workOrder}/signature-image', [WorkerPortalWorkOrderController::class, 'showSignatureImage'])->name('work-orders.signature-image');
        });
});

Route::prefix('sa')->name('sa.')->group(function () {
        Route::get('login', fn () => redirect()->route('login'))->name('login')->middleware('guest:agent');
        Route::post('login', [AuthController::class, 'login'])->name('login.submit')->middleware('guest:agent');
        Route::post('logout', [AgentAuthController::class, 'logout'])->name('logout')->middleware('auth:agent');

        Route::middleware(['auth:agent', 'tenant:agent', 'feature:sales_agents'])->group(function () {
            Route::get('/', function () {
                return redirect()->route(app(\App\Services\TenantFeatures::class)->enabled('agenda') ? 'sa.agenda.index' : 'sa.sales-cases.index');
            })->name('home');

            Route::middleware('feature:agenda')->group(function () {
                Route::get('agenda', [AgentPortalAgendaController::class, 'index'])->name('agenda.index');
                Route::get('agenda/create', [AgentPortalAgendaController::class, 'create'])->name('agenda.create');
                Route::post('agenda', [AgentPortalAgendaController::class, 'store'])->name('agenda.store');
                Route::get('agenda/{agendaItem}/edit', [AgentPortalAgendaController::class, 'edit'])->name('agenda.edit');
                Route::put('agenda/{agendaItem}', [AgentPortalAgendaController::class, 'update'])->name('agenda.update');
            });

            Route::get('sales-cases', [AgentPortalSalesCaseController::class, 'index'])->name('sales-cases.index');
            Route::get('sales-cases/{salesCase}', [AgentPortalSalesCaseController::class, 'show'])->name('sales-cases.show');
            Route::post('sales-cases/{salesCase}/accept', [AgentPortalSalesCaseController::class, 'accept'])->name('sales-cases.accept');
            Route::post('sales-cases/{salesCase}/reject', [AgentPortalSalesCaseController::class, 'reject'])->name('sales-cases.reject');
            Route::patch('sales-cases/{salesCase}', [AgentPortalSalesCaseController::class, 'update'])->name('sales-cases.update');
            Route::get('sales-cases/{salesCase}/quote/create', [AgentPortalQuoteController::class, 'create'])->name('sales-cases.quotes.create');
            Route::post('sales-cases/{salesCase}/quote', [AgentPortalQuoteController::class, 'store'])->name('sales-cases.quotes.store');
            Route::get('sales-cases/{salesCase}/quote/{quote}/edit', [AgentPortalQuoteController::class, 'edit'])->name('sales-cases.quotes.edit');
            Route::match(['PUT', 'PATCH'], 'sales-cases/{salesCase}/quote/{quote}', [AgentPortalQuoteController::class, 'update'])->name('sales-cases.quotes.update');
            Route::get('sales-cases/{salesCase}/quote/{quote}/pdf', [AgentPortalQuoteController::class, 'pdf'])->name('sales-cases.quotes.pdf');
            Route::post('sales-cases/{salesCase}/quote/{quote}/send-pdf-email', [AgentPortalQuoteController::class, 'sendPdfEmail'])->name('sales-cases.quotes.send_pdf_email');
        });
});

// Raggruppiamo qui tutte le rotte protette usando il middleware di auth standard
Route::post('logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

Route::middleware(['auth', 'tenant:web'])->group(function () {

    Route::resource('subjects', SubjectController::class);
    Route::patch('subjects/{subject}/restore', [SubjectController::class, 'restore'])->name('subjects.restore');

    Route::get('customers', function () {
        return redirect()->route('subjects.index', ['role' => 'customer']);
    })->name('customers.index');
    Route::resource('customers', CustomerController::class)->except(['index']);
    Route::patch('customers/{customer}/restore', [CustomerController::class, 'restore'])->name('customers.restore');

    Route::get('suppliers', function () {
        return redirect()->route('subjects.index', ['role' => 'supplier']);
    })->name('suppliers.index');
    Route::resource('suppliers', SupplierController::class)->except(['index']);
    Route::patch('suppliers/{supplier}/restore', [SupplierController::class, 'restore'])->name('suppliers.restore');

    Route::resource('products', ProductController::class);
    Route::patch('products/{product}/restore', [ProductController::class, 'restore'])->name('products.restore');
    Route::get('stock-movements', [StockMovementController::class, 'index'])->name('stock-movements.index');
    Route::post('stock-movements', [StockMovementController::class, 'store'])->name('stock-movements.store');

    Route::post('products/{product}/serials', [ProductSerialController::class, 'store'])->name('products.serials.store');
    Route::patch('products/{product}/serials/{serial}', [ProductSerialController::class, 'update'])->name('products.serials.update');
    Route::delete('products/{product}/serials/{serial}', [ProductSerialController::class, 'destroy'])->name('products.serials.destroy');

    Route::resource('product-categories', \App\Http\Controllers\ProductCategoryController::class);
    Route::resource('payment-methods', PaymentMethodController::class)->except(['show']);

    // Abbonamenti e Ticket (monte ore)
    Route::middleware('feature:assistance')->group(function () {
        Route::resource('subscriptions', SubscriptionController::class);
        Route::resource('customer-subscriptions', CustomerSubscriptionController::class);
        Route::post('customer-subscriptions/{customerSubscription}/invoice', [CustomerSubscriptionController::class, 'createInvoice'])->name('customer-subscriptions.invoice.store');
        // IMPORTANT: custom routes must stay BEFORE resource to avoid being caught by tickets.show
        Route::get('tickets/active-subscriptions', [TicketController::class, 'activeSubscriptions'])->name('tickets.active_subscriptions');
        Route::resource('tickets', TicketController::class);
        Route::post('tickets/{ticket}/invoice', [TicketController::class, 'createInvoice'])->name('tickets.invoice.store');
        Route::post('tickets/{ticket}/close-and-invoice', [TicketController::class, 'closeAndCreateInvoice'])->name('tickets.close_and_invoice');
    });

    // Addresses and contacts
    Route::resource('addresses', \App\Http\Controllers\AddressController::class);
    Route::resource('contacts', \App\Http\Controllers\ContactController::class);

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
    Route::post('quotes/{quote}/send-pdf-email', [QuoteController::class, 'sendPdfEmail'])->name('quotes.send_pdf_email');

    // DDT (Documenti di Trasporto)
    Route::get('ddts/customer-shipping-addresses', [DdtController::class, 'customerShippingAddresses'])->name('ddts.customer_shipping_addresses');
    Route::get('ddts/{ddt}/signatures', [DdtController::class, 'editSignatures'])->name('ddts.signatures.edit');
    Route::put('ddts/{ddt}/signatures', [DdtController::class, 'updateSignatures'])->name('ddts.signatures.update');
    Route::get('ddts/{ddt}/signature-image/{kind}', [DdtController::class, 'showSignatureImage'])->name('ddts.signature-image');
    Route::resource('ddts', DdtController::class);
    Route::get('ddt-options', [DdtOptionController::class, 'index'])->name('ddt-options.index');
    Route::post('ddt-options/{type}', [DdtOptionController::class, 'store'])->name('ddt-options.store');
    Route::put('ddt-options/{type}/{id}', [DdtOptionController::class, 'update'])->name('ddt-options.update');
    Route::delete('ddt-options/{type}/{id}', [DdtOptionController::class, 'destroy'])->name('ddt-options.destroy');
    Route::post('ddts/from-orders', [DdtController::class, 'storeFromOrders'])->name('ddts.from_orders');
    Route::get('ddts/{ddt}/pdf', [DdtController::class, 'pdf'])->name('ddts.pdf');
    Route::post('ddts/{ddt}/send-pdf-email', [DdtController::class, 'sendPdfEmail'])->name('ddts.send_pdf_email');

    // Conto Terzi
    Route::middleware('feature:third_party')->group(function () {
        Route::resource('processing-types', ProcessingTypeController::class)->except(['show']);

        Route::resource('third-party-price-lists', ThirdPartyPriceListController::class)->except(['show']);
        Route::get('third-party-price-lists-export', [ThirdPartyPriceListController::class, 'exportCsv'])->name('third-party-price-lists.export');
        Route::post('third-party-price-lists-import', [ThirdPartyPriceListController::class, 'importCsv'])->name('third-party-price-lists.import');

        Route::resource('inbound-ddts', InboundDdtController::class)->only(['index', 'create', 'store', 'show']);

        Route::prefix('third-party')->name('third-party.')->group(function () {
            Route::get('open-inbounds', [ThirdPartyController::class, 'openInboundDdts'])->name('open-inbounds');
            Route::get('inbound/{inboundDdt}/availability', [ThirdPartyController::class, 'inboundAvailability'])->name('inbound-availability');
            Route::post('suggest-price', [ThirdPartyController::class, 'suggestPrice'])->name('suggest-price');
            Route::get('reports/availability', [ThirdPartyController::class, 'availabilityReport'])->name('reports.availability');
            Route::get('reports/movements', [ThirdPartyController::class, 'movementsReport'])->name('reports.movements');
        });
    });

    // WorkOrder generalizzato: disponibile su DDT e ticket
    Route::middleware('feature:workorder')->group(function () {
        Route::get('work-orders', [WorkOrderController::class, 'index'])->name('work-orders.index');
        Route::get('work-orders/{workOrder}/signature-image', [WorkOrderController::class, 'showSignatureImage'])->name('work-orders.signature-image');
        Route::post('work-orders/{workOrder}/close', [WorkOrderController::class, 'close'])->name('work-orders.close');
        Route::post('work-orders/{workOrder}/reopen', [WorkOrderController::class, 'reopen'])->name('work-orders.reopen');
        Route::get('ddts/{ddt}/work-order', [WorkOrderController::class, 'editDdt'])->name('ddts.work-order.edit');
        Route::put('ddts/{ddt}/work-order', [WorkOrderController::class, 'updateDdt'])->name('ddts.work-order.update');
    });

    Route::middleware(['feature:workorder', 'feature:assistance'])->group(function () {
        Route::get('tickets/{ticket}/work-order', [WorkOrderController::class, 'editTicket'])->name('tickets.work-order.edit');
        Route::put('tickets/{ticket}/work-order', [WorkOrderController::class, 'updateTicket'])->name('tickets.work-order.update');
    });

    // Fatture (Invoices)
    // IMPORTANT: custom routes must stay BEFORE resource to avoid being caught by invoices.show
    Route::get('invoices/create2', [\App\Http\Controllers\InvoiceController::class, 'create2'])->name('invoices.create2');
    Route::get('invoices/customer-shipping-addresses', [\App\Http\Controllers\InvoiceController::class, 'customerShippingAddresses'])->name('invoices.customer_shipping_addresses');
    Route::post('invoices/{invoice}/ddts', [\App\Http\Controllers\InvoiceController::class, 'storeDdt'])->name('invoices.ddts.store');
    Route::get('invoices/{invoice}/credit-notes/create', [CreditNoteController::class, 'createFromInvoice'])->name('invoices.credit-notes.create');
    Route::resource('invoices', \App\Http\Controllers\InvoiceController::class);
    Route::post('invoices/from-ddts', [\App\Http\Controllers\InvoiceController::class, 'storeFromDdts'])->name('invoices.from_ddts');
    Route::get('invoices/{invoice}/pdf', [\App\Http\Controllers\InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('invoices/{invoice}/send-pdf-email', [\App\Http\Controllers\InvoiceController::class, 'sendPdfEmail'])->name('invoices.send_pdf_email');
    Route::get('invoices/{invoice}/xml', [\App\Http\Controllers\InvoiceController::class, 'generateXml'])->name('invoices.generate_xml');
    Route::post('invoices/{invoice}/advance-payments', [AdvanceInvoiceController::class, 'registerPayment'])->name('invoices.advance-payments.store');

    // Note di Credito
    // IMPORTANT: custom routes must stay BEFORE resource to avoid being caught by credit-notes.show
    Route::get('credit-notes/{credit_note}/pdf', [CreditNoteController::class, 'pdf'])->name('credit-notes.pdf');
    Route::get('credit-notes/{credit_note}/xml', [CreditNoteController::class, 'generateXml'])->name('credit-notes.generate_xml');
    Route::resource('credit-notes', CreditNoteController::class);

    // FatturaPA - Gestione dell'invio delle fatture
    Route::prefix('fatturapa')->name('fatturapa.')->group(function () {
        Route::get('/', [FatturapaController::class, 'dashboard'])->name('dashboard');
        Route::get('json-test', [FatturapaController::class, 'jsonTest'])->name('json-test');
        Route::get('to-send', [FatturapaController::class, 'toSend'])->name('to-send');
        Route::get('list', [FatturapaController::class, 'list'])->name('list');

        // Invio fatture
        Route::get('send/{invoice}', [FatturapaController::class, 'sendForm'])->name('send-form');
        Route::post('send/{invoice}', [FatturapaController::class, 'send'])->name('send');
        Route::get('show/{invoice}', [FatturapaController::class, 'show'])->name('show');
        Route::post('check-status/{invoice}', [FatturapaController::class, 'checkStatus'])->name('check-status');

        // Invio note di credito
        Route::post('credit-notes/send/{credit_note}', [FatturapaCreditNoteController::class, 'send'])->name('credit-notes.send');
        Route::post('credit-notes/check-status/{credit_note}', [FatturapaCreditNoteController::class, 'checkStatus'])->name('credit-notes.check-status');
        Route::get('credit-notes/{credit_note}/download-xml', [FatturapaCreditNoteController::class, 'downloadXml'])->name('credit-notes.download-xml');
        Route::get('credit-notes/{credit_note}/download-receipt', [FatturapaCreditNoteController::class, 'downloadReceipt'])->name('credit-notes.download-receipt');

        // Download
        Route::get('{invoice}/download-xml', [FatturapaController::class, 'downloadXml'])->name('download-xml');
        Route::get('{invoice}/download-receipt', [FatturapaController::class, 'downloadReceipt'])->name('download-receipt');

        // Notifiche (legacy alias): ora pagina dedicata /notifications
        Route::get('notifications', [NotificationsController::class, 'index'])->name('notifications');
        Route::post('notifications/{notification}/fetch-file', [NotificationsController::class, 'fetchFileFromPool'])
            ->middleware('throttle:10,1')
            ->name('notifications.fetch-file');
        Route::get('notifications/{notification}/download-file', [NotificationsController::class, 'downloadStoredFile'])->name('notifications.download-file');
        Route::post('notifications/{notification}/mark-processed', [NotificationsController::class, 'markProcessed'])->name('notifications.mark-processed');
        Route::get('notifications/{notification}', [NotificationsController::class, 'show'])->name('notification-detail');
    });

    // Notifiche (pagina dedicata, indipendente da FatturaPA/Passive)
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationsController::class, 'index'])->name('index');
        Route::get('{notification}', [NotificationsController::class, 'show'])->name('show');
        Route::post('{notification}/fetch-file', [NotificationsController::class, 'fetchFileFromPool'])
            ->middleware('throttle:10,1')
            ->name('fetch-file');
        Route::get('{notification}/download-file', [NotificationsController::class, 'downloadStoredFile'])->name('download-file');
        Route::post('{notification}/mark-processed', [NotificationsController::class, 'markProcessed'])->name('mark-processed');
        Route::post('{notification}/import-received-invoice', [PassiveInvoiceController::class, 'importReceivedInvoiceFromPoolNotification'])
            ->middleware('throttle:10,1')
            ->name('import-received-invoice');
    });

    // Fatturazione Passiva - Ricezione fatture
    Route::prefix('passive-invoices')->name('passive-invoices.')->group(function () {
        Route::get('/', [PassiveInvoiceController::class, 'dashboard'])->name('dashboard');

        // Notifiche Pool: spostate in /notifications (manteniamo solo redirect GET)
        Route::get('notifications', [PassiveInvoiceController::class, 'notifications'])->name('notifications');
        Route::get('notifications/{notification}', [PassiveInvoiceController::class, 'notificationDetail'])->name('notification-detail');

        Route::get('list', [PassiveInvoiceController::class, 'index'])->name('index');
        Route::get('statistics', [PassiveInvoiceController::class, 'statistics'])->name('statistics');
        Route::get('unmatched-products', [PassiveInvoiceController::class, 'unmatchedProducts'])->name('unmatched-products');
        Route::post('unmatched-products/{unmatched}/resolve', [PassiveInvoiceController::class, 'resolveUnmatchedProduct'])->name('unmatched-products.resolve');
        Route::post('unmatched-products/{unmatched}/ignore', [PassiveInvoiceController::class, 'ignoreUnmatchedProduct'])->name('unmatched-products.ignore');
        Route::get('{invoice}', [PassiveInvoiceController::class, 'show'])->name('show');
        Route::get('{invoice}/download-xml', [PassiveInvoiceController::class, 'downloadXml'])->name('download-xml');

        Route::post('{invoice}/serials', [ReceivedInvoiceSerialController::class, 'store'])->name('serials.store');
        Route::delete('{invoice}/serials/{serial}', [ReceivedInvoiceSerialController::class, 'destroy'])->name('serials.destroy');

        // Righe fattura + magazzino (gestione ibrida)
        Route::post('{invoice}/lines/sync', [PassiveInvoiceController::class, 'syncLines'])->name('lines.sync');
        Route::post('{invoice}/lines/update', [PassiveInvoiceController::class, 'updateLines'])->name('lines.update');
        Route::post('{invoice}/inventory/apply', [PassiveInvoiceController::class, 'applyInventory'])->name('inventory.apply');

        // Azioni di gestione
        Route::post('download-all', [PassiveInvoiceController::class, 'downloadAll'])->name('download-all');
        Route::post('download-notifications', [PassiveInvoiceController::class, 'downloadAllNotifications'])->name('download-notifications');
        Route::post('download-notification-files', [PassiveInvoiceController::class, 'downloadNotificationFiles'])->name('download-notification-files');
        Route::post('process-all', [PassiveInvoiceController::class, 'processAll'])->name('process-all');
        Route::post('{invoice}/process', [PassiveInvoiceController::class, 'process'])->name('process');
        Route::post('{invoice}/archive', [PassiveInvoiceController::class, 'archive'])->name('archive');
        Route::post('{invoice}/reopen', [PassiveInvoiceController::class, 'reopen'])->name('reopen');
        Route::post('archive-all', [PassiveInvoiceController::class, 'archiveAll'])->name('archive-all');
    });

    // Contabilità (prima nota comune; partita doppia solo in ordinaria)
    Route::middleware('feature:accounting')->group(function () {
        Route::prefix('accounting')->name('accounting.')->middleware('role:admin')->group(function () {
            Route::get('/', [AccountingDashboardController::class, 'index'])->name('dashboard');

            Route::get('prima-nota', [PrimaNotaController::class, 'index'])->name('prima-nota.index');
            Route::get('prima-nota/{primaNota}', [PrimaNotaController::class, 'show'])->name('prima-nota.show');

            Route::get('scadenze', [ScadenzaController::class, 'index'])->name('scadenze.index');
            Route::post('scadenze/{scadenza}/pay', [ScadenzaController::class, 'pay'])->name('scadenze.pay');

            Route::get('pagamenti', [PagamentoController::class, 'index'])->name('pagamenti.index');

            Route::get('piano-dei-conti', [PianoDeiContiController::class, 'index'])->name('piano-dei-conti.index');
            Route::get('codici-iva', [CodiceIvaController::class, 'index'])->name('codici-iva.index');
            Route::get('codici-iva/create', [CodiceIvaController::class, 'create'])->name('codici-iva.create');
            Route::post('codici-iva', [CodiceIvaController::class, 'store'])->name('codici-iva.store');
            Route::get('codici-iva/{codiceIva}/edit', [CodiceIvaController::class, 'edit'])->name('codici-iva.edit');
            Route::put('codici-iva/{codiceIva}', [CodiceIvaController::class, 'update'])->name('codici-iva.update');
            Route::get('conti/create', [ContoController::class, 'create'])->name('conti.create');
            Route::get('conti/mastri/{mastro}/children', [ContoController::class, 'children'])->name('conti.children');
            Route::post('conti', [ContoController::class, 'store'])->name('conti.store');
            Route::get('conti/{conto}/edit', [ContoController::class, 'edit'])->name('conti.edit');
            Route::put('conti/{conto}', [ContoController::class, 'update'])->name('conti.update');
            Route::patch('conti/{conto}/toggle-active', [ContoController::class, 'toggleActive'])->name('conti.toggle-active');
        });
    });

    // Company Settings (Dati Aziendali)
    Route::get('company', [CompanySettingController::class, 'index'])->name('company.index')->middleware('role:admin');
    Route::get('company/edit', [CompanySettingController::class, 'edit'])->name('company.edit')->middleware('role:admin');
    Route::put('company', [CompanySettingController::class, 'update'])->name('company.update')->middleware('role:admin');
    Route::get('company/assistance', [CompanySettingController::class, 'editAssistance'])->name('company.assistance.edit')->middleware('role:admin');
    Route::put('company/assistance', [CompanySettingController::class, 'updateAssistance'])->name('company.assistance.update')->middleware('role:admin');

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

    // Gestione operai e team (solo admin)
    Route::middleware('feature:workorder')->group(function () {
        Route::resource('workers', WorkerController::class)
            ->except(['show'])
            ->middleware('role:admin');
        Route::get('workers/hours-report', [WorkerController::class, 'hoursReport'])
            ->name('workers.hours-report')
            ->middleware('role:admin');
        Route::get('workers/hours-report/export', [WorkerController::class, 'exportHoursReportCsv'])
            ->name('workers.hours-report.export')
            ->middleware('role:admin');
        Route::post('workers/{worker}/send-password-reset', [WorkerController::class, 'sendPasswordReset'])
            ->name('workers.send_password_reset')
            ->middleware('role:admin');
        Route::resource('work-teams', WorkTeamController::class)
            ->except(['show'])
            ->parameters(['work-teams' => 'workTeam'])
            ->middleware('role:admin');
    });

    Route::middleware('feature:sales_agents')->group(function () {
        Route::resource('agents', AgentController::class)
            ->except(['show'])
            ->middleware('role:admin');
        Route::post('agents/{agent}/send-password-reset', [AgentController::class, 'sendPasswordReset'])
            ->name('agents.send_password_reset')
            ->middleware('role:admin');

        Route::resource('sales-cases', SalesCaseController::class)
            ->except(['show', 'destroy'])
            ->middleware('role:admin');
        Route::get('sales-cases-report', [SalesCaseController::class, 'report'])
            ->name('sales-cases.report')
            ->middleware('role:admin');
    });

    Route::middleware('feature:agenda')->group(function () {
        Route::resource('agenda-items', AgendaItemController::class)
            ->except(['show'])
            ->middleware('role:admin');
    });

    Route::post('users/{user}/send-password-reset', [UserController::class, 'sendPasswordReset'])
        ->name('users.send_password_reset')
        ->middleware('role:admin');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('statistiche', [StatisticsController::class, 'index'])->name('statistics.index')->middleware('role:admin');

});
