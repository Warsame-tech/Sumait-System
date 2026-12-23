<?php

use App\Http\Controllers\Pharmacy\SalesController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('pharmacy')->name('pharmacy.')->controller(SalesController::class)->group(function () {
    Route::get('/', fn () => redirect()->route('pharmacy.requests.index'))->name('index');
    Route::get('/requested-medicines', 'requests')->name('requests.index');
    Route::get('/requested-medicines/{order}', 'requestDetails')->whereNumber('order')->name('requests.show');
    Route::get('/patients', 'patients')->name('patients');
    Route::get('/reports', 'reports')->name('reports.index');
    Route::get('/returns', 'returns')->name('returns.index');
    Route::get('/sales', 'index')->name('sales.index');
    Route::get('/sales/create', 'create')->name('sales.create');
    Route::post('/sales', 'save')->name('sales.store');
    Route::get('/sales/{sale}', 'show')->whereNumber('sale')->name('sales.show');
    Route::get('/sales/{sale}/edit', 'edit')->whereNumber('sale')->name('sales.edit');
    Route::put('/sales/{sale}', 'save')->whereNumber('sale')->name('sales.update');
    Route::post('/sales/{sale}/finalize', 'finalize')->whereNumber('sale')->name('sales.finalize');
    Route::post('/sales/{sale}/cancel', 'cancel')->whereNumber('sale')->name('sales.cancel');
    Route::post('/sales/{sale}/collect', 'collect')->whereNumber('sale')->name('sales.collect');
    Route::post('/sales/{sale}/return', 'returnSale')->whereNumber('sale')->name('sales.return');
    Route::get('/medicines', 'medicines')->name('medicines.index');
    Route::put('/medicines/{item}', 'medicine')->whereNumber('item')->name('medicines.update');
});
