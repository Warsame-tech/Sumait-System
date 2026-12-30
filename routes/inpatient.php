<?php

use App\Http\Controllers\Inpatient\InpatientController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('inpatient')->name('inpatient.')->controller(InpatientController::class)->group(function () {
    foreach (['dashboard', 'rooms', 'policies', 'current'] as $page) {
        Route::get('/'.$page, 'index')->defaults('page', $page)->name($page.'.index');
    }
    Route::get('/', fn () => redirect()->route('inpatient.dashboard.index'))->name('index');
    Route::get('/availability', 'availability')->name('availability');
    Route::post('/rooms', 'saveRoom')->name('rooms.store');
    Route::get('/rooms/{room}', 'room')->whereNumber('room')->name('rooms.show');
    Route::put('/rooms/{room}', 'saveRoom')->whereNumber('room')->name('rooms.update');
    Route::post('/rooms/{room}/beds', 'saveBed')->whereNumber('room')->name('beds.store');
    Route::put('/rooms/{room}/beds/{bed}', 'saveBed')->whereNumber(['room', 'bed'])->name('beds.update');
    Route::post('/policies', 'savePolicy')->name('policies.store');
    Route::get('/policies/{policy}', 'policy')->whereNumber('policy')->name('policies.show');
    Route::put('/policies/{policy}', 'savePolicy')->whereNumber('policy')->name('policies.update');
    Route::get('/current/{admission}', 'currentPatient')->whereNumber('admission')->name('current.show');
    Route::post('/current/{admission}/transfer', 'transfer')->whereNumber('admission')->name('current.transfer');
});

// Intake starts from the existing Patient Directory, never an inpatient list.
Route::middleware(['auth', 'permission:patients.index,can_view'])->prefix('patients/{patient}/inpatient-admission')
    ->whereNumber('patient')->name('patients.inpatient-admission.')->controller(InpatientController::class)->group(function () {
        Route::get('/', 'patientAdmission')->name('context');
        Route::get('/create', 'admissionPage')->name('create');
        Route::get('/{admission}/deposit-receipt', 'depositReceipt')->whereNumber('admission')->name('deposit-receipt');
        Route::post('/', 'admitPatient')->name('store');
    });

// Inpatient → IPD Billing (reception): admission list and the bill page.
Route::middleware('auth')->prefix('inpatient/billing')->name('inpatient.billing.')->controller(\App\Http\Controllers\Inpatient\IpdBillingController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{admission}', 'show')->whereNumber('admission')->name('show');
    Route::post('/{admission}', 'save')->whereNumber('admission')->name('save');
    Route::post('/{admission}/services', 'addService')->whereNumber('admission')->name('services.store');
    Route::delete('/{admission}/services/{line}', 'removeService')->whereNumber(['admission', 'line'])->name('services.destroy');
    Route::post('/{admission}/payments', 'pay')->whereNumber('admission')->name('payments.store');
    Route::post('/{admission}/discharge', 'approveDischarge')->whereNumber('admission')->name('discharge');
});
