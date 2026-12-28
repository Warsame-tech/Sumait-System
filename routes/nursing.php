<?php
use App\Http\Controllers\Nursing\NursingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('nursing')->name('nursing.')->controller(NursingController::class)->group(function () {
    Route::get('/', 'index')->name('dashboard.index');
    Route::get('/room-access', 'access')->name('access.index');
    Route::post('/room-access', 'saveAccess')->name('access.store');
    // These permission anchors reuse the single admission chart, without duplicate workspaces.
    Route::get('/charts', 'index')->defaults('workspace', 'chart')->name('chart.index');
    Route::get('/service-requests', 'index')->defaults('workspace', 'requests')->name('requests.index');
    // The Daily Activity Sheet opens from the Service Requests page (it has no menu item of its own).
    Route::redirect('/daily-activity-sheet', '/nursing/service-requests');
    Route::get('/admissions/{admission}/activity-sheet', 'activitySheet')->whereNumber('admission')->name('activity.show');
    Route::post('/admissions/{admission}/activity-sheet', 'saveActivitySheet')->whereNumber('admission')->name('activity.store');
    Route::get('/admissions/{admission}', 'chart')->whereNumber('admission')->name('chart.show');
    Route::get('/admissions/{admission}/catalog', 'catalog')->whereNumber('admission')->name('catalog');
    Route::get('/admissions/{admission}/service-panel', 'servicePanel')->whereNumber('admission')->name('services.panel');
    Route::post('/admissions/{admission}/entries', 'entry')->whereNumber('admission')->name('entries.store');
    Route::post('/admissions/{admission}/services', 'services')->whereNumber('admission')->name('services.store');
    Route::post('/admissions/{admission}/services/{item}/review', 'review')->whereNumber(['admission', 'item'])->name('services.review');
    Route::post('/admissions/{admission}/discharge-notice', 'notice')->whereNumber('admission')->name('notice');
    Route::post('/admissions/{admission}/doctor', 'doctor')->whereNumber('admission')->name('doctor');
    Route::post('/admissions/{admission}/bed', 'transfer')->whereNumber('admission')->name('transfer');
});
