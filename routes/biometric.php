<?php

use App\Http\Controllers\Hr\BiometricDeviceController;
use App\Http\Controllers\Hr\IclockReceiverController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web','auth','permission:employees.index,can_edit'])->group(function(){
    Route::get('/employees/{employee}/biometric-mapping',[\App\Http\Controllers\Hr\EmployeeBiometricMappingController::class,'show'])->whereNumber('employee')->name('employees.biometric-mapping.show');
    Route::post('/employees/{employee}/biometric-mapping',[\App\Http\Controllers\Hr\EmployeeBiometricMappingController::class,'store'])->whereNumber('employee')->name('employees.biometric-mapping.store');
});

Route::get('/hr/attendance-reports',[\App\Http\Controllers\Hr\AttendanceReportController::class,'index'])
    ->middleware(['web','auth','permission:hr.attendance-reports.index,can_view'])->name('hr.attendance-reports.index');

// Dedicated stateless receiver: no cookies, browser authentication, session, or CSRF middleware.
Route::middleware('throttle:120,1')->group(function () {
    Route::get('/iclock/cdata', [IclockReceiverController::class, 'receive']);
    Route::post('/iclock/cdata', [IclockReceiverController::class, 'receive']);
    Route::get('/iclock/getrequest', [IclockReceiverController::class, 'receive']);
});

Route::middleware(['web', 'auth'])->prefix('hr/biometric-devices')->name('hr.biometric-devices.')->controller(BiometricDeviceController::class)->group(function () {
    Route::get('/', 'index')->name('index')->middleware('permission:hr.biometric-devices.index,can_view');
    Route::get('/employees', 'employees')->name('employees')->middleware('permission:hr.biometric-devices.index,can_edit');
    Route::post('/', 'store')->name('store')->middleware('permission:hr.biometric-devices.index,can_create');
    Route::get('/{device}', 'show')->whereNumber('device')->name('show')->middleware('permission:hr.biometric-devices.index,can_view');
    Route::put('/{device}', 'update')->whereNumber('device')->name('update')->middleware('permission:hr.biometric-devices.index,can_edit');
    Route::get('/{device}/logs', 'logs')->whereNumber('device')->name('logs')->middleware('permission:hr.biometric-devices.index,can_view');
    Route::get('/{device}/presence', 'presence')->whereNumber('device')->name('presence')->middleware('permission:hr.biometric-devices.index,can_view');
    Route::post('/{device}/mappings', 'mapping')->whereNumber('device')->name('mappings')->middleware('permission:hr.biometric-devices.index,can_edit');
    Route::post('/{device}/network-test', 'networkTest')->whereNumber('device')->name('network-test')->middleware(['permission:hr.biometric-devices.index,can_edit', 'throttle:6,1']);
    Route::get('/{device}/users', 'deviceUsers')->whereNumber('device')->name('users')->middleware('permission:hr.biometric-devices.index,can_view');
    Route::post('/{device}/read-attendance', 'readAttendance')->whereNumber('device')->name('read-attendance')->middleware(['permission:hr.biometric-devices.index,can_edit','throttle:6,1']);
    Route::get('/{device}/read-progress', 'readProgress')->whereNumber('device')->name('read-progress')->middleware('permission:hr.biometric-devices.index,can_edit');
});
