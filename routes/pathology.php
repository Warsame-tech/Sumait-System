<?php

use App\Http\Controllers\Pathology\PathologyController;
use Illuminate\Support\Facades\Route;

// Pathology menu. Each page checks its own submenu permission (pathology.*).
Route::middleware('auth')->prefix('pathology')->name('pathology.')->controller(PathologyController::class)->group(function () {
    foreach (['collection', 'accept', 'results', 'approve', 'reports', 'cancel'] as $page) {
        Route::get('/'.$page, 'index')->defaults('page', $page)->name($page);
    }
    Route::get('/collection/{order}', 'collectForm')->whereNumber('order')->name('collection.form');
    Route::post('/collection/{order}', 'collect')->whereNumber('order')->name('collection.store');
    Route::post('/accept', 'accept')->name('accept.store');
    Route::get('/results/{sample}', 'resultForm')->where('sample', '[A-Za-z0-9-]+')->name('results.form');
    Route::post('/results/{sample}', 'saveResults')->where('sample', '[A-Za-z0-9-]+')->name('results.store');
    Route::post('/approve', 'approve')->name('approve.store');
    Route::post('/approve/advice', 'advise')->name('approve.advice');
    Route::get('/reports/print', 'print')->name('reports.print');
    Route::post('/cancel/{order}', 'cancel')->whereNumber('order')->name('cancel.store');
    Route::get('/discharge', 'discharge')->name('discharge');
    Route::post('/discharge/{admission}', 'decideDischarge')->whereNumber('admission')->name('discharge.store');
    foreach (array_keys(PathologyController::MASTERS) as $type) {
        Route::get('/masters/'.$type, 'masters')->defaults('type', $type)->name('masters.'.$type);
        Route::post('/masters/'.$type, 'saveMaster')->defaults('type', $type)->name('masters.'.$type.'.store');
        Route::put('/masters/'.$type.'/{record}', 'saveMaster')->defaults('type', $type)->whereNumber('record')->name('masters.'.$type.'.update');
    }
});
