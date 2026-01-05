<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\AuthController;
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

    Route::resource('orders', OrderController::class);
    // Stampa PDF per un singolo ordine
    Route::get('orders/{order}/pdf', [OrderController::class, 'pdf'])->name('orders.pdf');

    // Profilo utente
    Route::get('profile', function () {
        return view('profile');
    })->name('profile');

    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard');
});

