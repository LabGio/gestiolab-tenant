<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\OrderController;

// Route per la homepage che restituisce la vista di benvenuto
Route::get('/', function () {
    return view('welcome');
});

// Route resource per i clienti: include tutte le operazioni CRUD (index, create, store, show, edit, update, destroy)
Route::resource('customers', CustomerController::class);

// Route per ripristinare un cliente eliminato tramite soft delete
Route::patch('customers/{customer}/restore', [CustomerController::class, 'restore'])->name('customers.restore');

// Route resource per i prodotti: include tutte le operazioni CRUD
Route::resource('products', ProductController::class);

// Route per ripristinare un prodotto eliminato tramite soft delete
Route::patch('products/{product}/restore', [ProductController::class, 'restore'])->name('products.restore');

// Route resource per gli ordini: include tutte le operazioni CRUD
Route::resource('orders', OrderController::class);
