<?php
require __DIR__.'/pharmacy.php';
require __DIR__.'/inpatient.php';
require __DIR__.'/nursing.php';
require __DIR__.'/pathology.php';
require __DIR__.'/radiology.php';

use App\Http\Controllers\Accounting\AccountingPeriodController;
use App\Http\Controllers\Accounting\AccountingSettingController;
use App\Http\Controllers\Accounting\ChartOfAccountController;
use App\Http\Controllers\Accounting\CostCenterController;
use App\Http\Controllers\Accounting\FiscalYearController;
use App\Http\Controllers\Accounting\JournalEntryController;
use App\Http\Controllers\CityController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\DiagnosticGroupController;
use App\Http\Controllers\DiagnosticTemplateController;
use App\Http\Controllers\DiagnosticTestController;
use App\Http\Controllers\Procurement\PurchaseRequestController;
use App\Http\Controllers\StateController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| AUTHENTICATION CONTROLLER
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\Auth\LoginController;

/*
|--------------------------------------------------------------------------
| DASHBOARD CONTROLLERS
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardSwitchController;

/*
|--------------------------------------------------------------------------
| ADMINISTRATION CONTROLLERS
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\GroupPermissionController;

/*
|--------------------------------------------------------------------------
| HUMAN RESOURCES CONTROLLERS
|--------------------------------------------------------------------------
*/

use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\ConsultationPolicyController;
use App\Http\Controllers\ConsultationController;

/*
|--------------------------------------------------------------------------
| DR. SUMAIT HOSPITAL ERP - WEB ROUTES
|--------------------------------------------------------------------------
|
| Framework: Laravel 12
|
| Centralized Group Permission Middleware:
| permission:<submenu route>,<permission column>
|
| Supported permission columns:
|
| can_view
| can_create
| can_edit
| can_delete
| can_approve
| can_verify
| can_post
| can_reverse
|
| Every operational route is protected according
| to its appropriate group permission.
|
| Dashboard access remains controlled separately
| using the existing user dashboard assignments.
|
|--------------------------------------------------------------------------
*/


/*
|--------------------------------------------------------------------------
| 1. HOME ROUTE
|--------------------------------------------------------------------------
*/

Route::get('/', function () {

    return auth()->check()
        ? redirect()->route('dashboards')
        : redirect()->route('login');

})->name('home');


/*
|--------------------------------------------------------------------------
| 2. GUEST AUTHENTICATION
|--------------------------------------------------------------------------
|
| Preserve the existing custom authentication system.
|
*/

Route::middleware('guest')->group(function () {

    /*
    | Login Page
    */

    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');

    /*
    | Login Submission
    */

    Route::post('/login', [LoginController::class,'login'  ])->name('login.submit');

});


/*
|--------------------------------------------------------------------------
| 3. AUTHENTICATED ERP ROUTES
|--------------------------------------------------------------------------
*/

Route::middleware('auth')->group(function () {
    Route::prefix('clinical/pathology-master')->name('pathology-master.')->group(function () {
        Route::get('/', [\App\Http\Controllers\PathologyMasterController::class, 'index'])->name('index')->middleware('permission:pathology-master.index,can_view');
        Route::get('/lookups/{kind}', [\App\Http\Controllers\PathologyMasterController::class, 'lookups'])->name('lookups')->middleware('permission:pathology-master.index,can_view');
        Route::post('/antibiotic-mappings/bulk', [\App\Http\Controllers\MicrobiologyAntibioticMappingController::class, 'bulk'])->name('antibiotic-mappings.bulk')->middleware('permission:pathology-master.index,can_view');
        foreach (['groups' => 'App\\Http\\Controllers\\PathologyGroupController', 'samples' => 'App\\Http\\Controllers\\LabSampleController', 'tests' => 'App\\Http\\Controllers\\PathologyTestController', 'parameters' => 'App\\Http\\Controllers\\LabParameterController', 'test-parameters' => 'App\\Http\\Controllers\\PathologyTestParameterController', 'reference-ranges' => 'App\\Http\\Controllers\\LabReferenceRangeController', 'organisms' => 'App\\Http\\Controllers\\MicrobiologyOrganismController', 'antibiotics' => 'App\\Http\\Controllers\\MicrobiologyAntibioticController', 'methods' => 'App\\Http\\Controllers\\MicrobiologyMethodController', 'antibiotic-mappings' => 'App\\Http\\Controllers\\MicrobiologyAntibioticMappingController', 'group-series' => 'App\\Http\\Controllers\\PathologyGroupSeriesController', 'external-laboratories' => 'App\\Http\\Controllers\\ExternalLaboratoryController'] as $component => $controller) {
            Route::prefix($component)->name($component.'.')->controller($controller)->group(function () {
                Route::get('/', 'index')->name('index')->middleware('permission:pathology-master.index,can_view');
                Route::post('/', 'store')->name('store')->middleware('permission:pathology-master.index,can_create');
                Route::get('/{record}', 'show')->whereNumber('record')->name('show')->middleware('permission:pathology-master.index,can_view');
                Route::put('/{record}', 'update')->whereNumber('record')->name('update')->middleware('permission:pathology-master.index,can_edit');
                Route::patch('/{record}/status', 'toggleStatus')->whereNumber('record')->name('status')->middleware('permission:pathology-master.index,can_edit');
            });
        }
    });

    // Radiology/imaging masters only; no patient orders, reports, or billing operations.
    foreach ([
        'diagnostic-groups' => [DiagnosticGroupController::class, 'diagnosticGroup'],
        'diagnostic-templates' => [DiagnosticTemplateController::class, 'diagnosticTemplate'],
        'diagnostic-tests' => [DiagnosticTestController::class, 'diagnosticTest'],
    ] as $prefix => [$controller, $parameter]) {
        Route::prefix($prefix)->name($prefix.'.')->controller($controller)->group(function () use ($prefix, $parameter) {
            Route::get('/', 'index')->name('index')->middleware('permission:'.$prefix.'.index,can_view');
            if ($prefix === 'diagnostic-templates') {
                Route::get('/assignment-options', 'assignmentOptions')->name('assignment-options')->middleware('permission:diagnostic-templates.index,can_view');
                Route::post('/preview', 'preview')->name('preview')->middleware('permission:diagnostic-templates.index,can_view');
                Route::get('/{diagnosticTemplate}/assigned-tests', 'assignedTests')->name('assigned-tests')->middleware('permission:diagnostic-templates.index,can_view');
            }
            if ($prefix === 'diagnostic-tests') {
                Route::get('/lookups/{type}', 'lookups')->name('lookups')->middleware('permission:diagnostic-tests.index,can_view');
            }
            Route::post('/', 'store')->name('store')->middleware('permission:'.$prefix.'.index,can_create');
            Route::put('/{'.$parameter.'}', 'update')->name('update')->middleware('permission:'.$prefix.'.index,can_edit');
            Route::patch('/{'.$parameter.'}/status', 'toggleStatus')->name('status')->middleware('permission:'.$prefix.'.index,can_edit');
        });
    }

    /*
    |--------------------------------------------------------------------------
    | 3.1 COMMON DASHBOARD ENTRY
    |--------------------------------------------------------------------------
    |
    | DashboardController@index resolves the selected
    | or assigned default dashboard.
    |
    */

    Route::get('/dashboards', [
        DashboardController::class,
        'index'
    ])->name('dashboards');


    /*
    |--------------------------------------------------------------------------
    | 3.2 INDIVIDUAL DASHBOARDS
    |--------------------------------------------------------------------------
    |
    | All nine dashboards use one DashboardController.
    |
    | DashboardController@show must verify the user's
    | active dashboard assignments before rendering.
    |
    | These routes deliberately do not use submenu
    | permission middleware.
    |
    | Dashboard assignment security is separate from
    | group-based menu permissions.
    |
    */

    Route::prefix('dashboards')
        ->name('dashboards.')
        ->group(function () {

            /*
            | Administration Dashboard
            */

            Route::get('/administration', [
                DashboardController::class,
                'show'
            ])
                ->defaults('dashboards', 'administration')
                ->name('administration');


            /*
            | Clinical Dashboard
            */

            Route::get('/clinical', [
                DashboardController::class,
                'show'
            ])
                ->defaults('dashboards', 'clinical')
                ->name('clinical');

            /*
|--------------------------------------------------------------------------
| DOCTOR DASHBOARD
|--------------------------------------------------------------------------
*/

            Route::get('/doctor', [DashboardController::class,'show'])->defaults('dashboards', 'doctor')->name('doctor');



            /*
            | Nursing Dashboard
            */

            Route::get('/nursing', [
                DashboardController::class,
                'show'
            ])
                ->defaults('dashboards', 'nursing')
                ->name('nursing');


            /*
            | Pharmacy Dashboard
            */

            Route::get('/pharmacy', [
                DashboardController::class,
                'show'
            ])
                ->defaults('dashboards', 'pharmacy')
                ->name('pharmacy');


            /*
            | Laboratory Dashboard
            */

            Route::get('/laboratory', [
                DashboardController::class,
                'show'
            ])
                ->defaults('dashboards', 'laboratory')
                ->name('laboratory');


            /*
            | Radiology Dashboard
            */

            Route::get('/radiology', [
                DashboardController::class,
                'show'
            ])
                ->defaults('dashboards', 'radiology')
                ->name('radiology');


            /*
            | Accounting Dashboard
            */

            Route::get('/accounting', [
                DashboardController::class,
                'show'
            ])
                ->defaults('dashboards', 'accounting')
                ->name('accounting');


            /*
            | Inventory Dashboard
            */

            Route::get('/inventory', [
                DashboardController::class,
                'show'
            ])
                ->defaults('dashboards', 'inventory')
                ->name('inventory');


            /*
            | Human Resources Dashboard
            */

            Route::get('/human-resources', [
                DashboardController::class,
                'show'
            ])
                ->defaults('dashboards', 'human-resources')
                ->name('human-resources');

        });


    /*
    |--------------------------------------------------------------------------
    | 3.3 DASHBOARD SWITCHING
    |--------------------------------------------------------------------------
    |
    | Existing DashboardSwitchController is preserved.
    |
    | It must verify that the requested dashboard is
    | assigned to the authenticated user.
    |
    */

    Route::post('/dashboards/switch', [
        DashboardSwitchController::class,
        'switch'
    ])->name('dashboards.switch');


    /*
    |--------------------------------------------------------------------------
    | 3.4 DEPARTMENTS MANAGEMENT
    |--------------------------------------------------------------------------
    |
    | Permission submenu route: departments.index
    |
    */

    Route::prefix('departments')->name('departments.')->group(function () {

            /*
            | View Departments
            */

            Route::get('/', [ DepartmentController::class,'index' ])->middleware(
                    'permission:departments.index,can_view'
                )
                ->name('index');


            /*
            | Create Department
            */

            Route::post('/', [
                DepartmentController::class,
                'store'
            ])
                ->middleware(
                    'permission:departments.index,can_create'
                )
                ->name('store');


            /*
            | Update Department
            */

            Route::put('/{department}', [
                DepartmentController::class,
                'update'
            ])
                ->middleware(
                    'permission:departments.index,can_edit'
                )
                ->name('update');


            /*
            | Change Department Status
            */

            Route::patch('/{department}/status', [
                DepartmentController::class,
                'toggleStatus'
            ])
                ->middleware(
                    'permission:departments.index,can_edit'
                )
                ->name('status');

        });


    /*
    |--------------------------------------------------------------------------
    | 3.5 EMPLOYEE MANAGEMENT
    |--------------------------------------------------------------------------
    |
    | Permission submenu route: employees.index
    |
    */

    // Consultation is an action on a registered patient, not a separate directory.
    Route::prefix('patients/consultation')->name('consultations.')
        ->controller(ConsultationController::class)->group(function () {
            Route::get('/receivables', 'receivables')->name('receivables')->middleware('permission:patients.index,can_view');
            Route::get('/{consultation}/transaction', 'transaction')->name('transaction')->middleware('permission:patients.index,can_view');
            Route::get('/', 'create')->name('create')->middleware('permission:patients.index,can_create');
            Route::post('/quote', 'quote')->name('quote')->middleware('permission:patients.index,can_create');
            Route::post('/', 'store')->name('store')->middleware('permission:patients.index,can_create');
        });

    Route::prefix('consultation-policies')
        ->name('consultation-policies.')
        ->controller(ConsultationPolicyController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index')
                ->middleware('permission:consultation-policies.index,can_view');
            Route::post('/', 'store')->name('store')
                ->middleware('permission:consultation-policies.index,can_create');
            Route::put('/{consultationPolicy}', 'update')->name('update')
                ->middleware('permission:consultation-policies.index,can_edit');
            Route::patch('/{consultationPolicy}/status', 'toggleStatus')->name('status')
                ->middleware('permission:consultation-policies.index,can_edit');
        });

    Route::prefix('doctors')
        ->name('doctors.')
        ->controller(DoctorController::class)
        ->group(function () {
            Route::get('/', 'index')->name('index')
                ->middleware('permission:doctors.index,can_view');
            Route::get('/eligible-employees', 'eligibleEmployees')->name('eligible-employees')
                ->middleware('permission:doctors.index,can_view');
            Route::post('/', 'store')->name('store')
                ->middleware('permission:doctors.index,can_create');
            Route::put('/{doctor}', 'update')->name('update')
                ->middleware('permission:doctors.index,can_edit');
            Route::patch('/{doctor}/status', 'toggleStatus')->name('status')
                ->middleware('permission:doctors.index,can_edit');
        });

    Route::prefix('employees')
        ->name('employees.')
        ->group(function () {

            /*
            | View Employees
            */

            Route::get('/', [
                EmployeeController::class,
                'index'
            ])
                ->middleware(
                    'permission:employees.index,can_view'
                )
                ->name('index');


            /*
            | Create Employee
            */

            Route::post('/', [
                EmployeeController::class,
                'store'
            ])
                ->middleware(
                    'permission:employees.index,can_create'
                )
                ->name('store');


            /*
            | Update Employee
            */

            Route::put('/{employee}', [
                EmployeeController::class,
                'update'
            ])
                ->middleware(
                    'permission:employees.index,can_edit'
                )
                ->name('update');


            /*
            | Change Employee Status
            */

            Route::patch('/{employee}/status', [
                EmployeeController::class,
                'changeStatus'
            ])
                ->middleware(
                    'permission:employees.index,can_edit'
                )
                ->name('status');

        });


    /*
    |--------------------------------------------------------------------------
    | 3.6 GROUPS MANAGEMENT
    |--------------------------------------------------------------------------
    |
    | Permission submenu route: groups.index
    |
    */

    Route::prefix('groups')
        ->name('groups.')
        ->group(function () {

            /*
            | View Groups
            */

            Route::get('/', [
                GroupController::class,
                'index'
            ])
                ->middleware(
                    'permission:groups.index,can_view'
                )
                ->name('index');


            /*
            | Create Group
            */

            Route::post('/', [
                GroupController::class,
                'store'
            ])
                ->middleware(
                    'permission:groups.index,can_create'
                )
                ->name('store');


            /*
            | Update Group
            */

            Route::put('/{group}', [
                GroupController::class,
                'update'
            ])
                ->middleware(
                    'permission:groups.index,can_edit'
                )
                ->name('update');


            /*
            | Change Group Status
            */

            Route::patch('/{group}/status', [
                GroupController::class,
                'changeStatus'
            ])
                ->middleware(
                    'permission:groups.index,can_edit'
                )
                ->name('status');

        });


    /*
    |--------------------------------------------------------------------------
    | 3.7 USERS MANAGEMENT
    |--------------------------------------------------------------------------
    |
    | Permission submenu route: users.index
    |
    */

    Route::prefix('users')
        ->name('users.')
        ->group(function () {

            /*
            | View Users
            */

            Route::get('/', [
                UserController::class,
                'index'
            ])
                ->middleware(
                    'permission:users.index,can_view'
                )
                ->name('index');


            /*
            | Create User
            */

            Route::post('/', [
                UserController::class,
                'store'
            ])
                ->middleware(
                    'permission:users.index,can_create'
                )
                ->name('store');


            /*
            | Update User
            */

            Route::put('/{user}', [
                UserController::class,
                'update'
            ])
                ->middleware(
                    'permission:users.index,can_edit'
                )
                ->name('update');


            /*
            | Change User Status
            */

            Route::patch('/{user}/status', [
                UserController::class,
                'changeStatus'
            ])
                ->middleware(
                    'permission:users.index,can_edit'
                )
                ->name('status');


            /*
            | Reset User Password
            */

            Route::patch('/{user}/password', [
                UserController::class,
                'resetPassword'
            ])
                ->middleware(
                    'permission:users.index,can_edit'
                )
                ->name('password');

        });


    /*
    |--------------------------------------------------------------------------
    | 3.8 GROUP PERMISSIONS MANAGEMENT
    |--------------------------------------------------------------------------
    |
    | Permission submenu route: group-permissions.index
    |
    | This protects access to the permission management
    | interface itself.
    |
    | Ordinary groups must have explicit permission
    | to view or modify group access settings.
    |
    */

    Route::prefix('group-permissions')
        ->name('group-permissions.')
        ->group(function () {

            /*
            | Group Permissions Page
            */

            Route::get('/', [
                GroupPermissionController::class,
                'index'
            ])
                ->middleware(
                    'permission:group-permissions.index,can_view'
                )
                ->name('index');


            /*
            | Load Selected Group Permissions
            */

            Route::get('/{group}', [
                GroupPermissionController::class,
                'show'
            ])
                ->middleware(
                    'permission:group-permissions.index,can_view'
                )
                ->name('show');


            /*
            | Save Selected Group Permissions
            */

            Route::put('/{group}', [
                GroupPermissionController::class,
                'update'
            ])
                ->middleware(
                    'permission:group-permissions.index,can_edit'
                )
                ->name('update');

        });


    /*
    |--------------------------------------------------------------------------
    | 3.9 LOGOUT
    |--------------------------------------------------------------------------
    |
    | Logout remains available to all authenticated users.
    |
    | No submenu permission is required to log out.
    |
    */

    // Mandatory password change (first login or after an administrator reset).
    Route::get('/password/change', [\App\Http\Controllers\Auth\PasswordChangeController::class, 'show'])
        ->name('password.change');
    Route::put('/password/change', [\App\Http\Controllers\Auth\PasswordChangeController::class, 'update'])
        ->name('password.change.update');

    Route::post('/logout', [
        LoginController::class,
        'logout'
    ])->name('logout');


    /*
    |--------------------------------------------------------------------------
    | 3.10 FUTURE ERP MODULES
    |--------------------------------------------------------------------------
    |
    | Register future clinical, pharmacy, laboratory,
    | inventory, procurement and accounting routes here.
    |
    | Each operational route must use its own permission.
    |
    | Examples:
    |
    | View:
    | permission:module.index,can_view
    |
    | Create:
    | permission:module.index,can_create
    |
    | Update:
    | permission:module.index,can_edit
    |
    | Delete:
    | permission:module.index,can_delete
    |
    | Approve:
    | permission:module.index,can_approve
    |
    | Verify:
    | permission:module.index,can_verify
    |
    | Post:
    | permission:module.index,can_post
    |
    | Reverse:
    | permission:module.index,can_reverse
    |
    |--------------------------------------------------------------------------
    */




    /*
    |--------------------------------------------------------------------------
    | STATES MANAGEMENT
    |--------------------------------------------------------------------------
    |
    | Permission submenu: states.index
    |
    */


    /*
    |--------------------------------------------------------------------------
    | STATES MANAGEMENT
    |--------------------------------------------------------------------------
    */

    Route::prefix('states')
        ->name('states.')
        ->group(function () {

            /*
            | View States
            */
            Route::get('/', [
                StateController::class,
                'index']) ->middleware('permission:states.index,can_view')->name('index');

            /*
            | Create State
            */
            Route::post('/', [StateController::class,'store'])->middleware('permission:states.index,can_create')->name('store');

            /*
            | Update State
            */
            Route::put('/{state}', [StateController::class,'update' ]) ->middleware('permission:states.index,can_edit') ->name('update');

            /*
            | Activate / Deactivate State
            */
            Route::patch('/{state}/status', [ StateController::class, 'toggleStatus'])->middleware('permission:states.index,can_edit') ->name('status');

        });


    /*
    |--------------------------------------------------------------------------
    | CITIES MANAGEMENT
    |--------------------------------------------------------------------------
    |
    | Permission submenu: cities.index
    |
    */

    Route::prefix('cities')
        ->name('cities.')
        ->group(function () {

            /*
            | View Cities
            */
            Route::get('/', [
                CityController::class,
                'index'
            ])
                ->middleware('permission:cities.index,can_view')
                ->name('index');


            /*
            | Create City
            */
            Route::post('/', [
                CityController::class,
                'store'
            ])
                ->middleware('permission:cities.index,can_create')
                ->name('store');


            /*
            | Update City
            */
            Route::put('/{city}', [CityController::class, 'update' ]) ->middleware('permission:cities.index,can_edit') ->name('update');

            /*
            | Activate / Deactivate City
            */
            Route::patch('/{city}/status', [
                CityController::class,'toggleStatus']) ->middleware('permission:cities.index,can_edit') ->name('status');

            /*
            | Dependent Cities By State
            |
            | GET /cities/by-state/{state}
            */
            Route::get('/by-state/{state}', [CityController::class, 'byState'])->middleware('permission:cities.index,can_view')->name('by-state');

        });



    /*
    |--------------------------------------------------------------------------
    | PATIENT REGISTRATION AND SEARCH
    |--------------------------------------------------------------------------
    |
    | Permission submenu: patients.index
    |
    */

    Route::prefix('patients')
        ->name('patients.')
        ->group(function () {

            /*
            | Patient Search / Registration Page
            */
            Route::get('/', [PatientController::class,'index' ]) ->middleware('permission:patients.index,can_view') ->name('index');
            Route::get('/{patient}/history', [PatientController::class, 'history'])
                ->middleware('permission:patients.index,can_view')->name('history');
            Route::get('/{patient}/opd-services', [PatientController::class, 'opdServices'])
                ->middleware('permission:patients.index,can_view')->name('opd-services');
            Route::post('/{patient}/opd-services', [PatientController::class, 'billOpdServices'])
                ->middleware('permission:patients.index,can_create')->name('opd-services.store');
            Route::post('/{patient}/opd-services/{bill}/payments', [PatientController::class, 'collectOpdPayment'])
                ->middleware('permission:patients.index,can_create')->name('opd-services.payments.store');
            /*
            | Register Patient
            */
            Route::post('/', [ PatientController::class, 'store' ])->middleware('permission:patients.index,can_create')->name('store');
            /*
            | Update Patient
            */
            Route::put('/{patient}', [PatientController::class,'update'])->middleware('permission:patients.index,can_edit')->name('update');
            /*
            | Activate / Deactivate Patient
            */
            Route::patch('/{patient}/status', [PatientController::class, 'toggleStatus' ])->middleware('permission:patients.index,can_edit')->name('status');
            /*
            | Dependent State -> City lookup
            | For patient registration users
            */
            Route::get('/locations/cities/{state}', [ PatientController::class,'citiesByState'])->middleware('permission:patients.index,can_view')->name('cities');

        });



    /*
    |--------------------------------------------------------------------------
    | ACCOUNTING - CHART OF ACCOUNTS
    |--------------------------------------------------------------------------
    */

    Route::prefix('accounting')
        ->name('accounting.')
        ->group(function () {

            Route::prefix('accounts')
                ->name('accounts.')
                ->group(function () {

                    Route::get('/', [ ChartOfAccountController::class,'index' ]) ->middleware('permission:accounting.accounts.index,can_view' ) ->name('index');

                    Route::post('/', [ChartOfAccountController::class,'store'  ]) ->middleware('permission:accounting.accounts.index,can_create') ->name('store');

                    Route::put('/{account}', [ChartOfAccountController::class,'update'  ])->middleware('permission:accounting.accounts.index,can_edit' )->name('update');

                    Route::patch('/{account}/status', [ChartOfAccountController::class,]) ->middleware('permission:accounting.accounts.index,can_edit')->name('status');
                });
        });



    /*
    |--------------------------------------------------------------------------
    | Accounting - Fiscal Year Management
    |--------------------------------------------------------------------------
    */

    Route::prefix('accounting/fiscal-years')
        ->name('accounting.fiscal-years.')
        ->controller(FiscalYearController::class)
        ->group(function () {

            Route::get('/', 'index')->name('index') ->middleware('permission:accounting.fiscal-years.index,can_view');

            Route::post('/', 'store')->name('store')->middleware('permission:accounting.fiscal-years.index,can_create');

            Route::put('/{fiscalYear}', 'update')->name('update') ->middleware('permission:accounting.fiscal-years.index,can_edit');

            Route::post('/{fiscalYear}/open', 'open')->name('open')->middleware('permission:accounting.fiscal-years.index,can_approve');

            Route::post('/{fiscalYear}/close', 'close') ->name('close') ->middleware('permission:accounting.fiscal-years.index,can_post');
        });



    /*
    |--------------------------------------------------------------------------
    | Accounting Period Management
    |--------------------------------------------------------------------------
    */

    Route::prefix('accounting/periods')
        ->name('accounting.periods.')
        ->controller(AccountingPeriodController::class)
        ->group(function () {

            Route::get('/', 'index')->name('index')  ->middleware('permission:accounting.periods.index,can_view');

            Route::post('/', 'store')->name('store')->middleware('permission:accounting.periods.index,can_create');

            Route::put('/{accountingPeriod}', 'update') ->name('update')->middleware('permission:accounting.periods.index,can_edit');

            Route::post('/generate-monthly', 'generateMonthly') ->name('generate') ->middleware('permission:accounting.periods.index,can_create');

            Route::post('/{accountingPeriod}/open', 'open') ->name('open')->middleware('permission:accounting.periods.index,can_approve');

            Route::post('/{accountingPeriod}/close', 'close')->name('close') ->middleware('permission:accounting.periods.index,can_post');
        });



    /*
    |--------------------------------------------------------------------------
    | Accounting - Cost Centers
    |--------------------------------------------------------------------------
    */

    Route::prefix('accounting/cost-centers')
        ->name('accounting.cost-centers.')
        ->controller(CostCenterController::class)
        ->group(function () {

            Route::get('/', 'index')->name('index') ->middleware('permission:accounting.cost-centers.index,can_view');

            Route::get('/options', 'options')->name('options') ->middleware('auth');

            Route::post('/', 'store') ->name('store') ->middleware('permission:accounting.cost-centers.index,can_create');

            Route::put('/{costCenter}', 'update') ->name('update')->middleware( 'permission:accounting.cost-centers.index,can_edit');

            Route::patch('/{costCenter}/status', 'toggleStatus') ->name('status') ->middleware('permission:accounting.cost-centers.index,can_edit' );
        });


    /*
    |--------------------------------------------------------------------------
    | Accounting - Professional Journal Management
    |--------------------------------------------------------------------------
    */

    Route::prefix('accounting/reports')->name('accounting.reports.')->group(function () {
        Route::get('/general-ledger', [\App\Http\Controllers\Accounting\AccountingReportController::class, 'generalLedger'])
            ->name('general-ledger')->middleware('permission:accounting.reports.general-ledger,can_view');
        Route::get('/trial-balance', [\App\Http\Controllers\Accounting\AccountingReportController::class, 'trialBalance'])
            ->name('trial-balance')->middleware('permission:accounting.reports.trial-balance,can_view');
    });

    Route::prefix('accounting/journals')
        ->name('accounting.journals.')
        ->controller(JournalEntryController::class)
        ->group(function () {

            Route::get('/', 'index')->name('index') ->middleware('permission:accounting.journals.index,can_view');

            Route::post('/', 'store')->name('store')  ->middleware('permission:accounting.journals.index,can_create');

            Route::get('/{journalEntry}', 'show') ->name('show')   ->middleware('permission:accounting.journals.index,can_view');

            Route::put('/{journalEntry}', 'update')->name('update')  ->middleware('permission:accounting.journals.index,can_edit');

            Route::post('/{journalEntry}/submit', 'submit')->name('submit')->middleware('permission:accounting.journals.index,can_edit');

            Route::post('/{journalEntry}/approve', 'approve') ->name('approve') ->middleware('permission:accounting.journals.index,can_approve');

            Route::post('/{journalEntry}/post', 'post')
                ->name('post') ->middleware('permission:accounting.journals.index,can_post');

            Route::post('/{journalEntry}/cancel', 'cancel')
                ->name('cancel') ->middleware('permission:accounting.journals.index,can_edit');

            Route::post('/{journalEntry}/reverse', 'reverse')
                ->name('reverse') ->middleware('permission:accounting.journals.index,can_reverse');
        });



    /*
    |--------------------------------------------------------------------------
    | Accounting Settings and Account Mapping
    |--------------------------------------------------------------------------
    */

    Route::prefix('accounting/settings')->name('accounting.settings.')  ->controller(AccountingSettingController::class) ->group(function () {

            Route::get('/', 'index')->name('index') ->middleware('permission:accounting.settings.index,can_view');

            Route::post('/', 'store') ->name('store')  ->middleware('permission:accounting.settings.index,can_create' );

            Route::put('/{accountingSetting}', 'update') ->name('update') ->middleware( 'permission:accounting.settings.index,can_edit' );
        });






    /*
    |--------------------------------------------------------------------------
    | DOCTOR DASHBOARD — MY CONSULTATION QUEUE
    |--------------------------------------------------------------------------
    */

    Route::get('/doctor-dashboard/consultations', [ DashboardController::class,'doctorQueue' ])->name('doctor-dashboard.consultations');
    foreach (['total','pending','finalized','in_progress'] as $doctorCategory) {
        Route::get('/doctor/visits/'.$doctorCategory,[DashboardController::class,'show'])
            ->defaults('dashboards','doctor')->defaults('category',$doctorCategory)
            ->middleware('permission:doctor.visits.'.$doctorCategory.',can_view')->name('doctor.visits.'.$doctorCategory);
    }



    /*
    |--------------------------------------------------------------------------
    | PROCUREMENT - PURCHASE REQUESTS
    |--------------------------------------------------------------------------
    |
    | One Blade:
    | resources/views/procurement/purchase-requests/index.blade.php
    |
    | All actions use the existing PurchaseRequestController.
    | No separate Create, Edit, Show or Approval Blade.
    |
    */

    foreach (['item-categories' => \App\Http\Controllers\Procurement\ItemCategoryController::class, 'items' => \App\Http\Controllers\Procurement\ItemMasterController::class] as $master => $controller) {
        Route::prefix('procurement/'.$master)->name('procurement.'.$master.'.')->controller($controller)->group(function () use ($master) {
            Route::get('/', 'index')->name('index')->middleware('permission:procurement.'.$master.'.index,can_view');
            if ($master === 'items') Route::get('/categories', 'categories')->name('categories')->middleware('permission:procurement.items.index,can_view');
            Route::post('/', 'store')->name('store')->middleware('permission:procurement.'.$master.'.index,can_create');
            Route::get('/{record}', 'show')->whereNumber('record')->name('show')->middleware('permission:procurement.'.$master.'.index,can_view');
            Route::put('/{record}', 'update')->whereNumber('record')->name('update')->middleware('permission:procurement.'.$master.'.index,can_edit');
            Route::patch('/{record}/status', 'toggleStatus')->whereNumber('record')->name('status')->middleware('permission:procurement.'.$master.'.index,can_edit');
        });
    }
    Route::prefix('procurement/supplier-invoices')->name('procurement.supplier-invoices.')->controller(\App\Http\Controllers\Procurement\SupplierInvoiceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/purchase-orders', 'purchaseOrders')->name('purchase-orders');
        Route::get('/purchase-orders/{purchaseOrder}/items', 'eligibleItems')->whereNumber('purchaseOrder')->name('eligible-items');
        Route::post('/', 'store')->name('store');
        Route::get('/{supplierInvoice}', 'show')->whereNumber('supplierInvoice')->name('show');
        Route::put('/{supplierInvoice}', 'update')->whereNumber('supplierInvoice')->name('update');
        Route::post('/{supplierInvoice}/{action}', 'action')->whereNumber('supplierInvoice')->whereIn('action', ['verify','post','cancel','reverse'])->name('action');
    });

    Route::prefix('procurement/store-transfers')->name('procurement.store-transfers.')->controller(\App\Http\Controllers\Procurement\StoreTransferController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:procurement.store-transfers.index,can_view');
        Route::get('/batches', 'batches')->name('batches')->middleware('permission:procurement.store-transfers.index,can_view');
        Route::post('/', 'store')->name('store')->middleware('permission:procurement.store-transfers.index,can_create');
        Route::get('/{storeTransfer}', 'show')->whereNumber('storeTransfer')->name('show')->middleware('permission:procurement.store-transfers.index,can_view');
        Route::put('/{storeTransfer}', 'update')->whereNumber('storeTransfer')->name('update')->middleware('permission:procurement.store-transfers.index,can_edit');
        Route::post('/{storeTransfer}/{action}', 'action')->whereNumber('storeTransfer')->whereIn('action', ['submit', 'approve', 'dispatch', 'receive', 'cancel'])->name('action');
    });

    Route::prefix('procurement/stock-movements')->name('procurement.stock-movements.')->controller(\App\Http\Controllers\Procurement\StockMovementController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/cards/{store}/{item}', 'card')->whereNumber(['store','item'])->name('card');
        Route::get('/cards/{store}/{item}/transactions', 'transactions')->whereNumber(['store','item'])->name('transactions');
        Route::get('/cards/{store}/{item}/print', 'printData')->whereNumber(['store','item'])->name('print');
    });

    Route::prefix('procurement/inventory')->name('procurement.inventory.')->controller(\App\Http\Controllers\Procurement\InventoryController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/balances', 'balances')->name('balances');
        Route::get('/movements', 'movements')->name('movements');
        Route::get('/lookups/{kind}', 'lookups')->whereIn('kind', ['stores', 'items'])->name('lookups');
        Route::get('/movements/{movement}', 'show')->whereNumber('movement')->name('show');
    });

    Route::prefix('procurement/goods-receipts')->name('procurement.goods-receipts.')->controller(\App\Http\Controllers\Procurement\GoodsReceiptController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:procurement.goods-receipts.index,can_view');
        Route::get('/purchase-orders', 'purchaseOrders')->name('purchase-orders')->middleware('permission:procurement.goods-receipts.index,can_view');
        Route::get('/purchase-orders/{purchaseOrder}', 'purchaseOrderDetails')->whereNumber('purchaseOrder')->name('purchase-order-details')->middleware('permission:procurement.goods-receipts.index,can_view');
        Route::get('/stores', 'stores')->name('stores')->middleware('permission:procurement.goods-receipts.index,can_view');
        Route::post('/', 'store')->name('store')->middleware('permission:procurement.goods-receipts.index,can_create');
        Route::get('/{goodsReceipt}', 'show')->whereNumber('goodsReceipt')->name('show')->middleware('permission:procurement.goods-receipts.index,can_view');
        Route::put('/{goodsReceipt}', 'update')->whereNumber('goodsReceipt')->name('update')->middleware('permission:procurement.goods-receipts.index,can_edit');
        Route::post('/{goodsReceipt}/{action}', 'action')->whereNumber('goodsReceipt')->whereIn('action', ['verify', 'return', 'post', 'cancel', 'reverse'])->name('action');
    });

    Route::prefix('procurement/stores')->name('procurement.stores.')->controller(\App\Http\Controllers\Procurement\StoreController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:procurement.stores.index,can_view');
        Route::get('/lookups/{kind}', 'lookups')->whereIn('kind', ['departments', 'employees', 'accounts'])->name('lookups')->middleware('permission:procurement.stores.index,can_view');
        Route::post('/', 'store')->name('store')->middleware('permission:procurement.stores.index,can_create');
        Route::get('/{store}', 'show')->whereNumber('store')->name('show')->middleware('permission:procurement.stores.index,can_view');
        Route::put('/{store}', 'update')->whereNumber('store')->name('update')->middleware('permission:procurement.stores.index,can_edit');
        Route::patch('/{store}/status', 'changeStatus')->whereNumber('store')->name('status')->middleware('permission:procurement.stores.index,can_edit');
        Route::patch('/{store}/default', 'setDefault')->whereNumber('store')->name('default')->middleware('permission:procurement.stores.index,can_edit');
    });

    Route::prefix('procurement/purchase-orders')->name('procurement.purchase-orders.')->controller(\App\Http\Controllers\Procurement\PurchaseOrderController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:procurement.purchase-orders.index,can_view');
        Route::get('/quotations', 'quotations')->name('quotations')->middleware('permission:procurement.purchase-orders.index,can_view');
        Route::get('/quotations/{quotation}', 'quotationDetails')->whereNumber('quotation')->name('quotation-details')->middleware('permission:procurement.purchase-orders.index,can_view');
        Route::post('/', 'store')->name('store')->middleware('permission:procurement.purchase-orders.index,can_create');
        Route::get('/{purchaseOrder}', 'show')->whereNumber('purchaseOrder')->name('show')->middleware('permission:procurement.purchase-orders.index,can_view');
        Route::put('/{purchaseOrder}', 'update')->whereNumber('purchaseOrder')->name('update')->middleware('permission:procurement.purchase-orders.index,can_edit');
        Route::post('/{purchaseOrder}/{action}', 'action')->whereNumber('purchaseOrder')->whereIn('action', ['submit', 'approve', 'cancel'])->name('action');
    });

    Route::prefix('procurement/quotations')->name('procurement.quotations.')->controller(\App\Http\Controllers\Procurement\SupplierQuotationController::class)->group(function () {
        Route::get('/', 'index')->name('index')->middleware('permission:procurement.quotations.index,can_view');
        Route::get('/rfqs', 'rfqs')->name('rfqs')->middleware('permission:procurement.quotations.index,can_view');
        Route::get('/suppliers', 'suppliers')->name('suppliers')->middleware('permission:procurement.quotations.index,can_view');
        Route::get('/rfqs/{rfq}', 'rfqDetails')->whereNumber('rfq')->name('rfq-details')->middleware('permission:procurement.quotations.index,can_view');
        Route::get('/rfqs/{rfq}/comparison', 'comparison')->whereNumber('rfq')->name('comparison')->middleware('permission:procurement.quotations.index,can_view');
        Route::post('/rfqs/{rfq}/{action}', 'rfqAction')->whereNumber('rfq')->whereIn('action',['reopen','no-award'])->name('rfq-action')->middleware('permission:procurement.quotations.index,can_approve');
        Route::post('/', 'store')->name('store')->middleware('permission:procurement.quotations.index,can_create');
        Route::get('/{quotation}', 'show')->whereNumber('quotation')->name('show')->middleware('permission:procurement.quotations.index,can_view');
        Route::put('/{quotation}', 'update')->whereNumber('quotation')->name('update')->middleware('permission:procurement.quotations.index,can_edit');
        Route::post('/{quotation}/{action}', 'action')->whereNumber('quotation')->whereIn('action',['submit','evaluate','award','reject','cancel','reverse'])->name('action');
    });

    Route::prefix('procurement/rfqs')->name('procurement.rfqs.')
        ->controller(\App\Http\Controllers\Procurement\RfqController::class)->group(function () {
            Route::get('/', 'index')->name('index')->middleware('permission:procurement.rfqs.index,can_view');
            Route::get('/purchase-requests', 'purchaseRequests')->name('purchase-requests')->middleware('permission:procurement.rfqs.index,can_view');
            Route::get('/suppliers', 'suppliers')->name('suppliers')->middleware('permission:procurement.rfqs.index,can_view');
            Route::get('/purchase-requests/{purchaseRequest}/items', 'approvedItems')->whereNumber('purchaseRequest')->name('approved-items')->middleware('permission:procurement.rfqs.index,can_view');
            Route::post('/', 'store')->name('store')->middleware('permission:procurement.rfqs.index,can_create');
            Route::get('/{rfq}', 'show')->whereNumber('rfq')->name('show')->middleware('permission:procurement.rfqs.index,can_view');
            Route::put('/{rfq}', 'update')->whereNumber('rfq')->name('update')->middleware('permission:procurement.rfqs.index,can_edit');
            Route::post('/{rfq}/issue', 'issue')->whereNumber('rfq')->name('issue')->middleware('permission:procurement.rfqs.index,can_approve');
            Route::post('/{rfq}/close', 'close')->whereNumber('rfq')->name('close')->middleware('permission:procurement.rfqs.index,can_approve');
            Route::post('/{rfq}/cancel', 'cancel')->whereNumber('rfq')->name('cancel')->middleware('permission:procurement.rfqs.index,can_view');
        });

    Route::prefix('procurement/suppliers')->name('procurement.suppliers.')
        ->controller(\App\Http\Controllers\Procurement\SupplierController::class)->group(function () {
            Route::get('/', 'index')->name('index')->middleware('permission:procurement.suppliers.index,can_view');
            Route::get('/lookups/{kind}', 'lookups')->name('lookups')->middleware('permission:procurement.suppliers.index,can_view');
            Route::post('/', 'store')->name('store')->middleware('permission:procurement.suppliers.index,can_create');
            Route::get('/{supplier}', 'show')->whereNumber('supplier')->name('show')->middleware('permission:procurement.suppliers.index,can_view');
            Route::put('/{supplier}', 'update')->whereNumber('supplier')->name('update')->middleware('permission:procurement.suppliers.index,can_edit');
            Route::patch('/{supplier}/status', 'changeStatus')->whereNumber('supplier')->name('status')->middleware('permission:procurement.suppliers.index,can_edit');
        });

    Route::prefix('procurement/purchase-request-approvals')->name('procurement.purchase-request-approvals.')
        ->controller(\App\Http\Controllers\Procurement\PurchaseRequestApprovalController::class)->group(function () {
            Route::get('/', 'index')->name('index')->middleware('permission:procurement.purchase-request-approvals.index,can_view');
            Route::get('/{purchaseRequest}', 'show')->whereNumber('purchaseRequest')->name('show')->middleware('permission:procurement.purchase-request-approvals.index,can_view');
            Route::post('/{purchaseRequest}/approve', 'approve')->whereNumber('purchaseRequest')->name('approve')->middleware('permission:procurement.purchase-request-approvals.index,can_approve');
            Route::post('/{purchaseRequest}/reject', 'reject')->whereNumber('purchaseRequest')->name('reject')->middleware('permission:procurement.purchase-request-approvals.index,can_approve');
        });

    Route::get('procurement/purchase-requests/item-options', [PurchaseRequestController::class,'itemOptions'])->name('procurement.purchase-requests.item-options');

    Route::prefix('procurement/purchase-requests')
        ->name('procurement.purchase-requests.')
        ->controller(PurchaseRequestController::class)
        ->group(function () {

            /*
            | View Purchase Requests
            | Main Blade + AJAX DataTables
            */
            Route::get('/', 'index')
                ->middleware(
                    'permission:procurement.purchase-requests.index,can_view'
                )
                ->name('index');

            /*
            | Create Purchase Request
            | Existing Add/Edit modal
            */
            Route::post('/', 'store')
                ->middleware(
                    'permission:procurement.purchase-requests.index,can_create'
                )
                ->name('store');

            /*
            | View Purchase Request
            | Returns JSON to the same Blade modal
            */
            Route::get('/{purchaseRequest}', 'show')
                ->middleware(
                    'permission:procurement.purchase-requests.index,can_view'
                )
                ->name('show');

            /*
            | Update Draft Purchase Request
            | Same Blade modal
            */
            Route::put('/{purchaseRequest}', 'update')
                ->middleware(
                    'permission:procurement.purchase-requests.index,can_edit'
                )
                ->name('update');

            /*
            | Submit Purchase Request
            */
            Route::post('/{purchaseRequest}/submit', 'submit')
                ->middleware(
                    'permission:procurement.purchase-requests.index,can_edit'
                )
                ->name('submit');

            /*
            | Full / Partial Approval
            */
            Route::post('/{purchaseRequest}/approve', 'approve')
                ->middleware(
                    'permission:procurement.purchase-request-approvals.index,can_approve'
                )
                ->name('approve');

            /*
            | Reject Purchase Request
            */
            Route::post('/{purchaseRequest}/reject', 'reject')
                ->middleware(
                    'permission:procurement.purchase-request-approvals.index,can_approve'
                )
                ->name('reject');

            /*
            | Cancel Purchase Request
            */
            Route::post('/{purchaseRequest}/cancel', 'cancel')
                ->middleware(
                    'permission:procurement.purchase-requests.index,can_edit'
                )
                ->name('cancel');
        });






});

Route::put('/system-settings/theme', [\App\Http\Controllers\ThemeSettingController::class, 'update'])
    ->middleware(['auth', 'permission:group-permissions.index,can_edit'])->name('system-settings.theme.update');
Route::get('/branding/logo/{version}', [\App\Http\Controllers\ThemeSettingController::class, 'logo'])->where('version','[a-f0-9-]+')->name('branding.logo');

Route::middleware('auth')->prefix('procurement/supplier-payments')->name('procurement.supplier-payments.')->controller(\App\Http\Controllers\Procurement\SupplierPaymentController::class)->group(function(){
 Route::get('/','index')->name('index')->middleware('permission:procurement.supplier-payments.index,can_view');
 Route::get('/invoices','invoices')->name('invoices')->middleware('permission:procurement.supplier-payments.index,can_view');
 Route::post('/','store')->name('store')->middleware('permission:procurement.supplier-payments.index,can_create');
 Route::get('/{supplierPayment}','show')->whereNumber('supplierPayment')->name('show')->middleware('permission:procurement.supplier-payments.index,can_view');
 Route::put('/{supplierPayment}','update')->whereNumber('supplierPayment')->name('update')->middleware('permission:procurement.supplier-payments.index,can_edit');
 foreach(['verify'=>'can_verify','post'=>'can_post','cancel'=>'can_edit','reverse'=>'can_reverse'] as $action=>$ability)Route::post('/{supplierPayment}/'.$action,'action')->whereNumber('supplierPayment')->defaults('action',$action)->name($action)->middleware('permission:procurement.supplier-payments.index,'.$ability);
});

Route::get('/reports/procurement', [\App\Http\Controllers\Reports\ProcurementReportController::class,'index'])->middleware(['auth','permission:reports.procurement.index,can_view'])->name('reports.procurement.index');

Route::middleware(['auth','permission:reports.patient-outstanding.index,can_view'])
    ->prefix('reports/patient-outstanding')->name('reports.patient-outstanding.')
    ->controller(\App\Http\Controllers\Reports\PatientOutstandingController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{patient}', 'details')->whereNumber('patient')->name('details');
    });
Route::middleware('auth')->prefix('clinical/consultations')->name('clinical.doctor-consultations.')->controller(\App\Http\Controllers\Clinical\DoctorConsultationController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{consultation}', 'show')->whereNumber('consultation')->name('show');
    Route::get('/{consultation}/catalog', 'catalog')->whereNumber('consultation')->name('catalog');
    Route::post('/{consultation}/draft', 'save')->whereNumber('consultation')->defaults('action','draft')->name('draft');
    Route::post('/{consultation}/finalize', 'save')->whereNumber('consultation')->defaults('action','finalize')->name('finalize');
    Route::post('/{consultation}/orders/{kind}', 'submit')->whereNumber('consultation')->name('submit');
    Route::post('/{consultation}/correction', 'correction')->whereNumber('consultation')->name('correction');
});
// Doctor Dashboard Service Request window; access is checked per admission (assigned doctor only).
Route::middleware('auth')->prefix('clinical/inpatients')->name('clinical.doctor-inpatients.')->controller(\App\Http\Controllers\Clinical\DoctorInpatientController::class)->group(function () {
    Route::get('/{admission}/service-panel', 'panel')->whereNumber('admission')->name('panel');
    Route::get('/{admission}/catalog', 'catalog')->whereNumber('admission')->name('catalog');
    Route::post('/{admission}/services', 'store')->whereNumber('admission')->name('store');
    Route::post('/{admission}/services/{item}/review', 'review')->whereNumber(['admission', 'item'])->name('review');
});
Route::middleware('auth')->prefix('management/clinical-masters')->name('management.clinical-masters.')
    ->controller(\App\Http\Controllers\ClinicalMasterController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'save')->name('store');
        Route::put('/{term}', 'save')->whereNumber('term')->name('update');
        Route::patch('/{term}/status', 'status')->whereNumber('term')->name('status');
    });
foreach (array_keys(\App\Models\ClinicalTerm::masterKinds()) as $masterKind) {
    Route::get('/clinical/masters/'.str_replace('_', '-', $masterKind), function () use ($masterKind) {
        return view('management.clinical-masters.index', ['masterKind' => $masterKind]);
    })->middleware(['auth','permission:clinical.masters.'.$masterKind.',can_view'])->name('clinical.masters.'.$masterKind);
}
Route::get('/clinical/masters/physical_examination', fn () => redirect()->route('clinical.masters.physical_examination'))
    ->middleware(['auth', 'permission:clinical.masters.physical_examination,can_view']);
foreach (['laboratory','radiology','procedure','prescription'] as $clinicalKind) {
    Route::get('/clinical/orders/'.$clinicalKind, [\App\Http\Controllers\Clinical\ClinicalOrderController::class,'index'])->middleware('auth')->defaults('kind',$clinicalKind)->name('clinical.orders.'.$clinicalKind);
    Route::put('/clinical/orders/'.$clinicalKind.'/{order}', [\App\Http\Controllers\Clinical\ClinicalOrderController::class,'update'])->middleware('auth')->whereNumber('order')->defaults('kind',$clinicalKind)->name('clinical.orders.'.$clinicalKind.'.update');
}
