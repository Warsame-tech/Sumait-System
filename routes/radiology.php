<?php

use App\Http\Controllers\Radiology\RadiologyController;
use Illuminate\Support\Facades\Route;

// Radiology menu. Each page checks its own submenu permission (radiology.*).
Route::middleware('auth')->prefix('radiology')->name('radiology.')->controller(RadiologyController::class)->group(function () {
    foreach (['confirm', 'entry', 'approve', 'print', 'cancel'] as $page) {
        Route::get('/'.$page, 'index')->defaults('page', $page)->name($page);
    }
    Route::post('/confirm', 'confirm')->name('confirm.store');
    Route::get('/entry/{order}', 'entryForm')->whereNumber('order')->name('entry.form');
    Route::post('/entry/{order}', 'saveReport')->whereNumber('order')->name('entry.store');
    Route::post('/approve', 'approve')->name('approve.store');
    Route::get('/print/report', 'print')->name('print.report');
    Route::post('/cancel/{order}', 'cancel')->whereNumber('order')->name('cancel.store');
    Route::get('/discharge', 'discharge')->name('discharge');
    Route::post('/discharge/{admission}', 'decideDischarge')->whereNumber('admission')->name('discharge.store');
});
