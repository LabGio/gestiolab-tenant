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
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;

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

    Route::resource('product-categories', \App\Http\Controllers\ProductCategoryController::class);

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

    // Quotes (Preventivi)
    Route::resource('quotes', QuoteController::class);
    Route::get('quotes/{quote}/pdf', [QuoteController::class, 'pdf'])->name('quotes.pdf');

    // DDT (Documenti di Trasporto)
    Route::resource('ddts', DdtController::class);
    Route::get('ddts/{ddt}/pdf', [DdtController::class, 'pdf'])->name('ddts.pdf');

    // Fatture (Invoices)
    Route::resource('invoices', \App\Http\Controllers\InvoiceController::class);
    Route::get('invoices/{invoice}/pdf', [\App\Http\Controllers\InvoiceController::class, 'pdf'])->name('invoices.pdf');

    // Company Settings (Dati Aziendali)
    Route::get('company', [CompanySettingController::class, 'index'])->name('company.index');
    Route::get('company/edit', [CompanySettingController::class, 'edit'])->name('company.edit');
    Route::put('company', [CompanySettingController::class, 'update'])->name('company.update');

    // Company Addresses
    Route::get('company/addresses/create', [CompanySettingController::class, 'createAddress'])->name('company.addresses.create');
    Route::post('company/addresses', [CompanySettingController::class, 'storeAddress'])->name('company.addresses.store');
    Route::get('company/addresses/{address}/edit', [CompanySettingController::class, 'editAddress'])->name('company.addresses.edit');
    Route::put('company/addresses/{address}', [CompanySettingController::class, 'updateAddress'])->name('company.addresses.update');
    Route::delete('company/addresses/{address}', [CompanySettingController::class, 'destroyAddress'])->name('company.addresses.destroy');
    Route::post('company/addresses/{address}/default', [CompanySettingController::class, 'setDefaultAddress'])->name('company.addresses.default');

    // Profilo utente
    Route::get('profile', function () {
        return view('profile');
    })->name('profile');

    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');
});

