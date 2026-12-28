<?php
use App\Http\Controllers\Nursing\NursingController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('nursing')->name('nursing.')->controller(NursingController::class)->group(function () {
    Route::get('/', 'index')->name('dashboard.index');
    Route::get('/room-access', 'access')->name('access.index');
    Route::post('/room-access', 'saveAccess')->name('access.store');
    // Patient Charts, Service Requests and the Daily Activity Sheet are all opened from the Nursing Dashboard; old addresses lead there.
    Route::redirect('/charts', '/nursing')->name('chart.index');
    Route::redirect('/service-requests', '/nursing')->name('requests.index');
    Route::redirect('/daily-activity-sheet', '/nursing');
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
    Route::get('/admissions/{admission}/transfer-panel', 'transferPanel')->whereNumber('admission')->name('transfer.panel');
    Route::post('/admissions/{admission}/bed', 'transfer')->whereNumber('admission')->name('transfer');
    Route::get('/admissions/{admission}/doctor-panel', 'doctorPanel')->whereNumber('admission')->name('doctor.panel');
    Route::post('/admissions/{admission}/change-doctor', 'changeDoctor')->whereNumber('admission')->name('doctor.change');
    Route::get('/admissions/{admission}/discharge-panel', 'dischargePanel')->whereNumber('admission')->name('discharge.panel');
    Route::get('/admissions/{admission}/documents', 'documentPanel')->whereNumber('admission')->name('documents.panel');
    Route::post('/admissions/{admission}/documents/render', 'renderTemplate')->whereNumber('admission')->name('documents.render');
    Route::post('/admissions/{admission}/documents', 'saveDocument')->whereNumber('admission')->name('documents.store');
    Route::post('/document-templates', 'saveTemplate')->name('templates.store');
    Route::get('/admissions/{admission}/assessment', 'assessmentPanel')->whereNumber('admission')->name('assessment.panel');
    Route::post('/admissions/{admission}/assessment', 'saveAssessment')->whereNumber('admission')->name('assessment.store');
});
