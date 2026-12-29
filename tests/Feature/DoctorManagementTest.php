<?php

use App\Models\Consultation;
use App\Models\Dashboard;
use App\Models\Patient;
use App\Services\DashboardAccessService;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use App\Models\User;
use Database\Seeders\DoctorMenuSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    // Always isolate these tests from hospital data, including when .env specifies MySQL.
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    DB::purge('sqlite');
    DB::connection()->getPdo()->sqliteCreateFunction('CONCAT_WS', function ($separator, ...$parts) {
        return implode($separator, array_filter($parts, fn ($part) => $part !== null));
    });

    foreach (glob(database_path('migrations/2026_10_2[12]_*.php')) as $path) {
        (require $path)->up();
    }
    (require database_path('migrations/2026_10_23_100000_create_doctors_table.php'))->up();

    $group = Group::query()->create(['name' => 'Test HR', 'is_active' => true]);
    $menu = Menu::query()->create(['name' => 'Human Resources', 'is_active' => true]);
    $submenu = Submenu::query()->create([
        'menu_id' => $menu->id, 'name' => 'Employees', 'route_name' => 'employees.index',
        'sort_order' => 1, 'is_active' => true,
    ]);
    Permission::query()->create([
        'group_id' => $group->id, 'submenu_id' => $submenu->id,
        'can_view' => true, 'can_create' => true, 'can_edit' => true,
    ]);
    $this->seed(DoctorMenuSeeder::class);
    $this->user = User::query()->create([
        'username' => 'doctor-test', 'password' => 'test-password',
        'group_id' => $group->id, 'is_active' => true, 'must_change_password' => false,
    ]);
    $this->actingAs($this->user);

    $this->department = Department::query()->create([
        'name' => 'Consultation', 'code' => 'TEST-C', 'department_type' => 'clinical',
        'has_consultation' => true, 'is_active' => true,
    ]);
    foreach (['job_types', 'job_functions', 'branches', 'designations'] as $table) {
        $values = ['name' => 'Test'];
        if ($table !== 'job_types') {
            $values['code'] = 'TEST';
        }
        DB::table($table)->insert($values);
    }

    $this->employee = Employee::query()->create([
        'employee_no' => 'TEST-001', 'first_name' => 'Test', 'last_name' => 'Doctor',
        'sex' => 'female', 'phone' => '000000000', 'employment_status' => 'active',
        'department_id' => $this->department->id,
        'job_type_id' => 1, 'job_function_id' => 1, 'branch_id' => 1, 'designation_id' => 1,
    ]);
    $this->payload = [
        'employee_id' => $this->employee->id, 'medical_license_no' => 'TEST-LICENSE',
        'specialization' => 'Test specialty', 'qualification' => 'Test qualification',
        'consultation_fee' => '5.00', 'is_active' => '1',
    ];
});

test('doctors page renders within the dynamic HR menu and preserves existing pages', function () {
    Log::spy();
    $this->get(route('doctors.index'))->assertOk()->assertSee('Doctors Management')
        ->assertSee('doctorModal')->assertSee('First Visit Consultation Fee');
    $this->get(route('employees.index'))->assertOk();
    $patients = Submenu::query()->create([
        'menu_id' => Menu::query()->where('name', 'Human Resources')->value('id'),
        'name' => 'Patients', 'route_name' => 'patients.index', 'is_active' => true,
    ]);
    Permission::query()->create([
        'group_id' => $this->user->group_id, 'submenu_id' => $patients->id, 'can_view' => true,
    ]);
    $this->get(route('patients.index'))->assertOk();
    Log::shouldNotHaveReceived('error');
});

test('only eligible employees are returned and registered doctors are excluded except their own profile', function () {
    $this->getJson(route('doctors.eligible-employees'))->assertOk()->assertJsonPath('results.0.id', $this->employee->id);
    foreach (['on_leave', 'suspended', 'terminated'] as $status) {
        $this->employee->update(['employment_status' => $status]);
        $this->getJson(route('doctors.eligible-employees'))->assertJsonCount(0, 'results');
        $this->postJson(route('doctors.store'), $this->payload)->assertUnprocessable()->assertJsonValidationErrors('employee_id');
    }
    $this->employee->update(['employment_status' => 'active']);
    foreach ([['has_consultation' => false], ['has_consultation' => true, 'is_active' => false]] as $values) {
        $this->department->update($values);
        $this->getJson(route('doctors.eligible-employees'))->assertJsonCount(0, 'results');
        $this->postJson(route('doctors.store'), $this->payload)->assertUnprocessable();
    }
    $this->department->update(['is_active' => true]);
    $this->postJson(route('doctors.store'), $this->payload)->assertCreated();
    $doctor = Doctor::query()->firstOrFail();
    $this->getJson(route('doctors.eligible-employees'))->assertJsonCount(0, 'results');
    $this->getJson(route('doctors.eligible-employees', ['doctor_id' => $doctor->id]))
        ->assertJsonPath('results.0.id', $this->employee->id);
    expect($this->employee->doctor->id)->toBe($doctor->id);
});

test('register listing detail update pricing and status work without success logs or extra employees', function () {
    Log::spy();
    $this->postJson(route('doctors.store'), $this->payload)->assertCreated();
    $doctor = Doctor::query()->firstOrFail();
    $this->getJson(route('doctors.index'))->assertOk()
        ->assertJsonPath('data.0.employee.full_name', 'Test Doctor')
        ->assertJsonPath('data.0.consultation_fee', '5.00')
        ->assertJsonPath('data.0.follow_up_fee', '0.00')
        ->assertJsonPath('data.0.qualification', 'Test qualification');
    $this->putJson(route('doctors.update', $doctor), [...$this->payload, 'consultation_fee' => '8.00'])->assertOk();
    expect($doctor->fresh()->consultation_fee)->toBe('8.00');
    $this->patchJson(route('doctors.status', $doctor))->assertOk();
    expect(Doctor::query()->selectable()->count())->toBe(0);
    $this->patchJson(route('doctors.status', $doctor))->assertOk();
    expect(Doctor::query()->selectable()->count())->toBe(1);
    expect(Employee::query()->count())->toBe(1);
    Log::shouldNotHaveReceived('error');
    Log::shouldNotHaveReceived('info');
});

test('invalid values and duplicate employee associations are rejected', function () {
    $this->postJson(route('doctors.store'), [...$this->payload, 'employee_id' => 999999])
        ->assertUnprocessable()->assertJsonValidationErrors('employee_id');
    foreach (['-1', '10000000000.00', '8.001', '1e2', 'NaN'] as $fee) {
        $this->postJson(route('doctors.store'), [...$this->payload, 'consultation_fee' => $fee])
            ->assertUnprocessable()->assertJsonValidationErrors('consultation_fee');
    }
    $this->postJson(route('doctors.store'), [...$this->payload, 'is_active' => 'active'])->assertUnprocessable();
    $this->postJson(route('doctors.store'), [...$this->payload, 'specialization' => str_repeat('a', 151)])->assertUnprocessable();
    $this->postJson(route('doctors.store'), [...$this->payload, 'consultation_fee' => '0.00'])->assertCreated();
    $this->postJson(route('doctors.store'), $this->payload)->assertConflict();
    expect(Doctor::query()->count())->toBe(1);
    $doctor = Doctor::query()->firstOrFail();
    $this->putJson(route('doctors.update', $doctor), [...$this->payload, 'consultation_fee' => '9999999999.99'])->assertOk();
    expect($doctor->fresh()->consultation_fee)->toBe('9999999999.99');
});

test('employee reassignment requires eligibility and cannot take another doctors employee', function () {
    $doctor = Doctor::query()->create($this->payload);
    $other = $this->employee->replicate();
    $other->employee_no = 'TEST-002';
    $other->save();
    $otherDoctor = Doctor::query()->create([...$this->payload, 'employee_id' => $other->id]);
    $this->putJson(route('doctors.update', $doctor), [...$this->payload, 'employee_id' => $other->id])->assertConflict();
    $third = $this->employee->replicate();
    $third->employee_no = 'TEST-003';
    $third->save();
    $this->putJson(route('doctors.update', $otherDoctor), [...$this->payload, 'employee_id' => $third->id])->assertOk();
    expect($otherDoctor->fresh()->employee_id)->toBe($third->id);
});

test('database unique and foreign key constraints preserve doctor and employee records', function () {
    $this->postJson(route('doctors.store'), $this->payload)->assertCreated();
    expect(fn () => Doctor::query()->create($this->payload))->toThrow(\Illuminate\Database\QueryException::class);
    expect(fn () => $this->employee->delete())->toThrow(\Illuminate\Database\QueryException::class);
    expect(Employee::query()->count())->toBe(1);
    expect(Doctor::query()->count())->toBe(1);
});

test('server filtering and ordering support the doctor directory', function () {
    $this->postJson(route('doctors.store'), $this->payload)->assertCreated();
    foreach (['employee_name' => 'Test Doctor', 'employee_no' => 'TEST-001', 'specialization' => 'specialty', 'medical_license_no' => 'LICENSE', 'department_id' => $this->department->id, 'is_active' => '1'] as $field => $value) {
        $this->getJson(route('doctors.index', [$field => $value]))->assertOk()->assertJsonPath('recordsFiltered', 1);
    }
    foreach (range(0, 7) as $column) {
        $this->getJson(route('doctors.index', ['order' => [['column' => $column, 'dir' => 'asc']], 'search' => ['value' => 'Test Doctor']]))
            ->assertOk()->assertJsonPath('recordsFiltered', 1);
    }
    $this->getJson(route('doctors.index', ['employee_name' => 'not found']))->assertJsonCount(0, 'data');
});

test('inactive employees and ineligible departments cannot be selected for future OPD or reactivated', function () {
    $doctor = Doctor::query()->create($this->payload);
    $this->employee->update(['employment_status' => 'suspended']);
    expect(Doctor::query()->selectable()->count())->toBe(0);
    $this->employee->update(['employment_status' => 'active']);
    $this->department->update(['has_consultation' => false]);
    expect(Doctor::query()->selectable()->count())->toBe(0);
    $this->patchJson(route('doctors.status', $doctor))->assertOk();
    $this->patchJson(route('doctors.status', $doctor))->assertUnprocessable();
    expect($doctor->fresh()->is_active)->toBeFalse();
});

test('consultation history prevents employee reassignment and survives deactivation', function () {
    $doctor = Doctor::query()->create($this->payload);
    Schema::create('consultations', function (Blueprint $table) {
        $table->id();
        $table->foreignId('doctor_id')->constrained('doctors');
    });
    DB::table('consultations')->insert(['doctor_id' => $doctor->id]);
    $other = $this->employee->replicate();
    $other->employee_no = 'TEST-002';
    $other->save();
    $this->putJson(route('doctors.update', $doctor), [...$this->payload, 'employee_id' => $other->id])->assertConflict();
    $this->putJson(route('doctors.update', $doctor), [...$this->payload, 'consultation_fee' => '8.00'])->assertOk();
    $this->getJson(route('doctors.index'))->assertJsonPath('data.0.employee_locked', true);
    $this->patchJson(route('doctors.status', $doctor))->assertOk();
    expect(DB::table('consultations')->count())->toBe(1);
    expect($doctor->fresh()->employee_id)->toBe($this->employee->id);
});

test('group permissions protect view create edit and status independently', function () {
    $doctor = Doctor::query()->create($this->payload);
    $permission = Permission::query()->whereHas('submenu', fn ($q) => $q->where('route_name', 'doctors.index'))->firstOrFail();
    $permission->update(['can_create' => false, 'can_edit' => false]);
    $this->getJson(route('doctors.index'))->assertOk();
    $this->postJson(route('doctors.store'), $this->payload)->assertForbidden();
    $this->putJson(route('doctors.update', $doctor), $this->payload)->assertForbidden();
    $this->patchJson(route('doctors.status', $doctor))->assertForbidden();
    $permission->update(['can_view' => false, 'can_create' => true, 'can_edit' => true]);
    $this->getJson(route('doctors.index'))->assertForbidden();
    $this->getJson(route('doctors.eligible-employees'))->assertForbidden();
    $this->postJson(route('doctors.store'), $this->payload)->assertForbidden();
    $this->putJson(route('doctors.update', $doctor), $this->payload)->assertForbidden();
    $this->patchJson(route('doctors.status', $doctor))->assertForbidden();
});

test('dynamic menu registration is idempotent and preserves customized permissions', function () {
    $permission = Permission::query()->whereHas('submenu', fn ($q) => $q->where('route_name', 'doctors.index'))->firstOrFail();
    $permission->update(['can_edit' => false]);
    $this->seed(DoctorMenuSeeder::class);
    expect(Submenu::query()->where('route_name', 'doctors.index')->count())->toBe(1);
    expect($permission->fresh()->can_edit)->toBeFalse();
    expect($permission->fresh()->can_delete)->toBeFalse();
});

describe('Doctor dashboard', function () {
beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'app.timezone' => 'Africa/Nairobi']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $path) (require $path)->up();
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-23 10:00:00', 'Africa/Nairobi'));
    $this->group = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    $this->department = Department::create(['name' => 'Outpatient', 'code' => 'OPD', 'department_type' => 'clinical', 'has_consultation' => true, 'is_active' => true]);
    foreach (['job_types', 'job_functions', 'branches', 'designations'] as $table) {
        DB::table($table)->insert($table === 'job_types' ? ['name' => 'Doctor'] : ['name' => 'Doctor', 'code' => 'DOC']);
    }
    $this->doctors = collect();
    foreach (['Amina', 'Other'] as $index => $name) {
        $employee = Employee::create(['employee_no' => 'DOC-'.($index + 1), 'first_name' => $name, 'last_name' => 'Doctor',
            'sex' => 'female', 'phone' => '123', 'employment_status' => 'active', 'department_id' => $this->department->id,
            'job_type_id' => 1, 'job_function_id' => 1, 'branch_id' => 1, 'designation_id' => 1]);
        $this->doctors->push(Doctor::create(['employee_id' => $employee->id, 'consultation_fee' => '8.00', 'specialization' => 'General Medicine', 'is_active' => true]));
    }
    $this->doctor = $this->doctors->first();
    $this->user = User::create(['employee_id' => $this->doctor->employee_id, 'username' => 'doctor-dashboard',
        'password' => 'password', 'group_id' => $this->group->id, 'is_active' => true, 'must_change_password' => false]);
    foreach (DashboardAccessService::DASHBOARDS as $index => $code) {
        $dashboard = Dashboard::create(['name' => ucfirst($code).' Dashboard', 'code' => $code, 'route_name' => 'dashboards.'.$code,
            'icon' => 'stethoscope', 'description' => 'Workspace', 'is_active' => true, 'sort_order' => $index]);
        $this->user->dashboards()->attach($dashboard->id, ['is_default' => $code === 'doctor']);
    }
    $this->patient = Patient::create(['uhid' => 'DSH202600001', 'first_name' => 'Mary', 'last_name' => 'Patient',
        'date_of_birth' => '1990-01-01', 'gender' => 'female', 'mobile_number' => '123', 'is_active' => true]);
    $this->visit = function (string $status, string $date = '2026-10-23 10:00:00', ?int $doctorId = null) {
        return Consultation::create(['consultation_no' => 'CON-'.(Consultation::count() + 1), 'patient_id' => $this->patient->id,
            'doctor_id' => $doctorId ?? $this->doctor->id, 'consultation_date' => $date, 'visit_type' => 'first_visit',
            'consultation_fee' => '8.00', 'discount_amount' => '0.00', 'status' => $status, 'registered_by' => $this->user->id]);
    };
    foreach (['pending', 'waiting', 'in_progress', 'completed', 'cancelled'] as $status) ($this->visit)($status);
    ($this->visit)('waiting', '2026-10-22 23:59:59');
    ($this->visit)('waiting', '2026-10-24 00:00:00');
    $this->foreignVisit = ($this->visit)('completed', '2026-10-23 11:00:00', $this->doctors->last()->id);
    $this->actingAs($this->user);
});

test('doctor dashboard defaults to the hospital date and displays real scoped statistics', function () {
    $this->get(route('dashboards.doctor'))->assertOk()->assertSee('Amina Doctor')->assertSee('General Medicine')->assertSee('Outpatient')
        ->assertSee('doctorVisitsTable')->assertSee('doctorConsultationModal')->assertDontSee('Start Consultation')
        ->assertViewHas('selectedDate', '2026-10-23')->assertViewHas('doctorStatistics', ['total' => 4, 'pending' => 2, 'in_progress' => 1, 'finalized' => 1, 'cancelled' => 1]);
    $this->getJson(route('doctor-dashboard.consultations', ['doctor_id' => $this->doctors->last()->id, 'draw' => 3]))
        ->assertOk()->assertJsonPath('draw', 3)->assertJsonPath('recordsTotal', 4)->assertJsonCount(4, 'data')
        ->assertJsonPath('statistics.total', 4)->assertDontSee($this->foreignVisit->consultation_no);
});

test('past dates category counts and empty dates use the same doctor and day', function () {
    foreach (['total' => 4, 'pending' => 2, 'in_progress' => 1, 'finalized' => 1] as $category => $count) {
        $this->getJson(route('doctor-dashboard.consultations', ['date' => '2026-10-23', 'category' => $category]))
            ->assertOk()->assertJsonPath('recordsFiltered', $count)->assertJsonCount($count, 'data');
    }
    $this->get(route('dashboards.doctor', ['date' => '2026-10-22']))->assertOk()->assertViewHas('selectedDate', '2026-10-22');
    $this->getJson(route('doctor-dashboard.consultations', ['date' => '2026-10-22']))->assertOk()->assertJsonPath('statistics.total', 1)->assertJsonCount(1, 'data');
    $this->getJson(route('doctor-dashboard.consultations', ['date' => '2020-01-01']))->assertOk()->assertJsonPath('statistics.total', 0)->assertJsonCount(0, 'data');
});

test('invalid dates and malformed queue filters return friendly validation errors', function () {
    foreach (['2026-02-30', '2026-1-01', 'invalid', '', ['2026-10-23']] as $date) {
        $this->getJson(route('dashboards.doctor', ['date' => $date]))->assertUnprocessable();
        $this->getJson(route('doctor-dashboard.consultations', ['date' => $date]))->assertUnprocessable();
    }
    foreach ([['category' => 'cancelled'], ['category' => ['total']], ['length' => -1], ['length' => 10000], ['start' => -1], ['search' => ['value' => ['bad']]]] as $invalid) {
        $this->getJson(route('doctor-dashboard.consultations', $invalid))->assertUnprocessable()->assertDontSee('SQLSTATE');
    }
});

test('queue searches and paginates with stable ordering without leaking other doctors', function () {
    foreach (['Mary', 'Patient', 'Mary Patient', 'Mary   Patient', 'DSH202600001', 'CON-4'] as $search) {
        $this->getJson(route('doctor-dashboard.consultations', ['search' => ['value' => $search]]))->assertOk()
            ->assertJsonPath('recordsFiltered', $search === 'CON-4' ? 1 : 4);
    }
    $this->getJson(route('doctor-dashboard.consultations', ['search' => ['value' => $this->foreignVisit->consultation_no]]))->assertOk()->assertJsonCount(0, 'data');
    for ($i = 0; $i < 30; $i++) ($this->visit)('waiting');
    $first = $this->getJson(route('doctor-dashboard.consultations', ['length' => 10]))->assertOk()->assertJsonCount(10, 'data')->json('data');
    $next = $this->getJson(route('doctor-dashboard.consultations', ['start' => 10, 'length' => 10]))->assertOk()->assertJsonCount(10, 'data')->json('data');
    expect(array_intersect(array_column($first, 'id'), array_column($next, 'id')))->toBe([]);
    expect($first[0]['id'])->toBeGreaterThan($first[1]['id']);
    foreach ([25, 50, 100] as $length) $this->getJson(route('doctor-dashboard.consultations', ['length' => $length]))->assertOk()->assertJsonCount(min(34, $length), 'data');
});

test('doctor dashboard assignment and active clinical identity are mandatory for both endpoints', function () {
    $dashboard = Dashboard::where('code', 'doctor')->firstOrFail();
    $assertDenied = function () {
        $this->getJson(route('dashboards.doctor'))->assertForbidden();
        $this->getJson(route('doctor-dashboard.consultations'))->assertForbidden();
    };
    $this->user->dashboards()->detach($dashboard->id); $assertDenied();
    $this->user->dashboards()->attach($dashboard->id);
    $this->doctor->update(['is_active' => false]); $assertDenied();
    $this->doctor->update(['is_active' => true]);
    $this->department->update(['has_consultation' => false]); $assertDenied();
    $this->department->update(['has_consultation' => true, 'is_active' => false]); $assertDenied();
    $this->department->update(['is_active' => true]);
    $employee = $this->doctor->employee;
    $employee->update(['employment_status' => 'suspended']); $this->user->unsetRelation('employee'); $assertDenied();
    $employee->update(['employment_status' => 'active']);
    // Without a doctor profile, a Super Administrator views the dashboard as a chosen doctor; anyone else is denied.
    $this->user->update(['employee_id' => null]); $this->user->unsetRelation('employee');
    $this->getJson(route('dashboards.doctor'))->assertOk()->assertSee('Admin view as');
    $this->group->update(['name' => 'Clinic Supervisor']); $this->user->unsetRelation('group'); $assertDenied();
});

test('existing dashboards and assignment based switching remain available', function () {
    foreach (DashboardAccessService::DASHBOARDS as $code) {
        $expectedView = view()->exists('dashboards.'.$code) ? 'dashboards.'.$code : 'dashboards.unavailable';
        $this->get(route('dashboards.'.$code))->assertOk()->assertViewIs($expectedView);
    }
    $dashboard = Dashboard::where('code', 'doctor')->firstOrFail();
    $this->post(route('dashboards.switch'), ['dashboard_id' => $dashboard->id])->assertRedirect(route('dashboards.doctor'))->assertSessionHas('active_dashboard_id', $dashboard->id);
    $this->user->dashboards()->detach($dashboard->id);
    $this->post(route('dashboards.switch'), ['dashboard_id' => $dashboard->id])->assertSessionHas('error');
});

test('guests cannot open the doctor dashboard or queue', function () {
    auth()->logout();
    $this->get(route('dashboards.doctor'))->assertRedirect(route('login'));
    $this->getJson(route('doctor-dashboard.consultations'))->assertUnauthorized();
});

test('doctor dashboard patient links respect patient directory permissions', function () {
    $this->get(route('dashboards.doctor'))->assertOk()->assertDontSee('>My Patients</a>', false)->assertSee('id="doctorPatientDirectory"', false)
        ->assertDontSee('>Patient Directory</a>', false);
    $menu = \App\Models\Menu::create(['name' => 'Patients', 'is_active' => true]);
    $submenu = \App\Models\Submenu::create(['menu_id' => $menu->id, 'name' => 'Patients', 'route_name' => 'patients.index', 'is_active' => true]);
    \App\Models\Permission::create(['group_id' => $this->group->id, 'submenu_id' => $submenu->id, 'can_view' => true]);
    $this->get(route('dashboards.doctor'))->assertOk()->assertSee('>Patient Directory</a>', false);
    $this->get(route('patients.index', ['uhid' => $this->patient->uhid]))->assertOk()
        ->assertSee('value="DSH202600001"', false);
});


});
