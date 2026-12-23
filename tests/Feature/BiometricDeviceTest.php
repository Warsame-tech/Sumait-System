<?php

use App\Models\{BiometricDevice, BiometricAttendanceLog, BiometricEmployeeMapping, Employee, Group, Menu, Submenu, Permission, User};
use App\Services\BiometricAttendanceImporter;
use Database\Seeders\BiometricDeviceMenuSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $path) (require $path)->up();
    (require database_path('migrations/2026_11_08_100000_create_biometric_foundation.php'))->up();
    (require database_path('migrations/2026_11_08_110000_allow_pending_biometric_identity.php'))->up();
    (require database_path('migrations/2026_11_08_120000_create_biometric_device_users.php'))->up();
    (require database_path('migrations/2026_11_08_140000_allow_pending_hr_employees.php'))->up();
    $menu = Menu::create(['name' => 'Human Resources', 'is_active' => true]);
    Submenu::create(['menu_id' => $menu->id, 'name' => 'Employees', 'route_name' => 'employees.index', 'is_active' => true, 'sort_order' => 1]);
    $this->seed(BiometricDeviceMenuSeeder::class);
    $this->group = Group::create(['name' => 'HR administrators', 'is_active' => true]);
    $this->user = User::create(['username' => 'biometric-test', 'password' => 'password', 'group_id' => $this->group->id, 'is_active' => true]);
    $this->submenu = Submenu::where('route_name', 'hr.biometric-devices.index')->firstOrFail();
    $this->device = BiometricDevice::create(['name' => 'Synthetic device', 'model' => 'Test fixture only', 'firmware' => 'fixture', 'serial_number' => 'TEST001', 'timezone' => 'Africa/Nairobi', 'is_active' => true, 'protocol_verified' => true, 'verification_evidence' => 'Synthetic test only', 'allowed_source_ip' => '127.0.0.1', 'client_certificate_sha256' => str_repeat('a', 64)]);
    config(['biometric.enabled' => true, 'biometric.deployment_mode' => 'internet']);
});

function biometricGrant($test, array $extra = []): Permission {
    return Permission::create(['group_id' => $test->group->id, 'submenu_id' => $test->submenu->id, 'can_view' => true, ...$extra]);
}

function biometricRequest($test, string $method, string $url, string $body = '', array $server = []) {
    $scheme = ($server['HTTPS'] ?? 'on') === 'off' ? 'http' : 'https';
    return $test->call($method, $scheme.'://localhost'.$url, [], [], [], ['HTTPS' => 'on', 'REMOTE_ADDR' => '127.0.0.1', 'CONTENT_TYPE' => 'text/plain', 'BIOMETRIC_MTLS_VERIFIED' => 'SUCCESS', 'BIOMETRIC_MTLS_SHA256' => str_repeat('a', 64), ...$server], $body);
}

function biometricEmployee(): Employee {
    // Populate the existing master dependencies, rather than introducing another employee structure.
    foreach (['job_types', 'job_functions', 'departments', 'designations', 'branches'] as $table) {
        $row = ['name' => 'Test '.$table, 'created_at' => now(), 'updated_at' => now()];
        if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'code')) $row['code'] = 'BIO';
        if ($table === 'departments') $row['department_type'] = 'administrative';
        DB::table($table)->insert($row);
    }
    return Employee::create(['employee_no' => 'HR001', 'first_name' => 'Synthetic', 'last_name' => 'Employee', 'sex' => 'female', 'phone' => '000', 'job_type_id' => 1, 'job_function_id' => 1, 'department_id' => 1, 'designation_id' => 1, 'branch_id' => 1, 'employment_status' => 'active']);
}

test('device staff import preserves IDs and existing staff without inventing HR details', function () {
    $existing = biometricEmployee();
    foreach (['1090' => 'Synthetic Employee', '0073' => 'New Device Employee'] as $pin => $name) {
        \App\Models\BiometricDeviceUser::create(['device_id' => $this->device->id, 'device_user_id' => (string) $pin, 'name' => $name, 'last_read_at' => now()]);
    }
    $service = app(\App\Services\BiometricEmployeeImport::class);
    $result = $service->run($this->device);
    expect($result['created'])->toBe(1)->and($result['reused'])->toBe(1)->and($result['mapped'])->toBe(2);
    $employee = Employee::where('employee_no', '0073')->firstOrFail();
    expect($employee->employment_status)->toBe('pending_hr')->and($employee->phone)->toBeNull()->and($employee->sex)->toBeNull()->and($employee->department_id)->toBeNull();
    expect($existing->fresh()->employee_no)->toBe('HR001');
    expect($service->run($this->device)['created'])->toBe(0)->and(Employee::count())->toBe(2)->and(BiometricEmployeeMapping::count())->toBe(2);
});

test('biometric menu registration is idempotent and grants no ordinary group access', function () {
    $this->seed(BiometricDeviceMenuSeeder::class);
    expect(Submenu::where('route_name', 'hr.biometric-devices.index')->count())->toBe(1);
    expect(Permission::count())->toBe(0);
    $this->actingAs($this->user)->getJson('/hr/biometric-devices')->assertForbidden();
    $this->getJson('/hr/biometric-devices/'.$this->device->id.'/logs')->assertForbidden();
    $this->postJson('/hr/biometric-devices/'.$this->device->id.'/mappings', [])->assertForbidden();
});

test('biometric submenu inherits existing system administrator HR access only', function () {
    $admin = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    $employees = Submenu::where('route_name', 'employees.index')->firstOrFail();
    Permission::create(['group_id' => $admin->id, 'submenu_id' => $employees->id, 'can_view' => true, 'can_create' => true, 'can_edit' => true]);
    $this->seed(BiometricDeviceMenuSeeder::class);
    $this->seed(BiometricDeviceMenuSeeder::class);
    $access = Permission::where('group_id', $admin->id)->where('submenu_id', $this->submenu->id)->firstOrFail();
    expect((bool) $access->can_view)->toBeTrue();
    expect((bool) $access->can_create)->toBeTrue();
    expect((bool) $access->can_edit)->toBeTrue();
    expect(Permission::where('group_id', $this->group->id)->count())->toBe(0);
    expect(Permission::where('submenu_id', $this->submenu->id)->count())->toBe(1);
    expect($this->submenu->menu_id)->toBe($employees->menu_id);
    $access->update(['can_edit' => false]);
    $this->seed(BiometricDeviceMenuSeeder::class);
    expect((bool) $access->fresh()->can_edit)->toBeFalse();
});

test('authorized page and datatables do not disclose ingress credentials', function () {
    biometricGrant($this);
    $this->actingAs($this->user)->get('/hr/biometric-devices')->assertOk()->assertSee('Device Directory')->assertSee('deviceEditor', false);
    $this->getJson('/hr/biometric-devices?draw=4&length=1')->assertOk()->assertJsonPath('draw', 4)->assertJsonPath('recordsTotal', 1)->assertJsonMissingPath('data.0.client_certificate_sha256');
    $this->getJson('/hr/biometric-devices/'.$this->device->id)->assertOk()->assertJsonMissingPath('device.allowed_source_ip');
    $this->putJson('/hr/biometric-devices/'.$this->device->id, [])->assertForbidden();
});

test('receiver is stateless but rejects serial-only authentication and spoofed headers', function () {
    $this->get('/iclock/cdata?SN=TEST001&options=all')->assertForbidden();
    biometricRequest($this, 'GET', '/iclock/cdata?SN=UNKNOWN&options=all')->assertForbidden();
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all', '', ['BIOMETRIC_MTLS_VERIFIED' => '', 'HTTP_BIOMETRIC_MTLS_VERIFIED' => 'SUCCESS'])->assertForbidden();
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all', '', ['BIOMETRIC_MTLS_SHA256' => str_repeat('b', 64)])->assertForbidden();
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all', '', ['REMOTE_ADDR' => '192.0.2.8'])->assertForbidden();
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all', '', ['HTTPS' => 'off'])->assertForbidden();
    expect($this->device->fresh()->last_seen_at)->toBeNull();
});

test('receiver rejects disabled unverified devices and global disable', function () {
    $this->device->update(['is_active' => false]);
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all')->assertForbidden();
    $this->device->update(['is_active' => true, 'protocol_verified' => false]);
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all')->assertForbidden();
    config(['biometric.enabled' => false]);
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all')->assertStatus(503);
});

test('synthetic initialization heartbeat punch retry and mapping work without browser session', function () {
    $employee = biometricEmployee();
    BiometricEmployeeMapping::create(['device_id' => $this->device->id, 'device_user_id' => '007', 'employee_id' => $employee->id, 'effective_from' => '2026-01-01 00:00:00']);
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all')->assertOk()->assertSee('GET OPTION FROM: TEST001');
    biometricRequest($this, 'GET', '/iclock/getrequest?SN=TEST001')->assertOk()->assertContent('OK');
    $body = "007\t2026-11-08 09:00:00\t0\t1\t0\t0\n007\t2026-11-08 09:00:01\t0\t1\t0\t0\n";
    for ($i = 0; $i < 2; $i++) biometricRequest($this, 'POST', '/iclock/cdata?SN=TEST001&table=ATTLOG', $body)->assertOk()->assertContent('OK: 2');
    expect(BiometricAttendanceLog::count())->toBe(2);
    expect(BiometricAttendanceLog::first()->employee_id)->toBe($employee->id);
    expect(BiometricAttendanceLog::first()->event_timestamp)->toBe('2026-11-08 06:00:00');
    expect(Employee::count())->toBe(1);
    expect($this->device->fresh()->connection_status)->toBe('Online');
    $this->travel(config('biometric.heartbeat_timeout') + 1)->seconds();
    expect($this->device->fresh()->connection_status)->toBe('Offline');
});

test('malformed batches unsupported template tables and oversize messages are rejected atomically', function () {
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all')->assertOk();
    foreach (["007\t2026-02-30 09:00:00\t0\t1", "007\t2026-11-08 09:00:00\t0\t1\nFP template", "FP\tSECRET_TEMPLATE"] as $body) {
        biometricRequest($this, 'POST', '/iclock/cdata?SN=TEST001&table=ATTLOG', $body)->assertStatus(422);
    }
    biometricRequest($this, 'POST', '/iclock/cdata?SN=TEST001&table=BIODATA', 'secret template')->assertStatus(400);
    biometricRequest($this, 'POST', '/iclock/cdata?SN=TEST001&table=ATTLOG', str_repeat('x', 65537))->assertStatus(413);
    expect(BiometricAttendanceLog::count())->toBe(0);
    expect($this->device->fresh()->last_sync_at)->toBeNull();
    $this->post('/iclock/devicecmd')->assertNotFound();
});

test('unmatched events stay unmatched and changed mappings preserve history', function () {
    biometricGrant($this, ['can_edit' => true]);
    $employee = biometricEmployee();
    $this->actingAs($this->user);
    $path = '/hr/biometric-devices/'.$this->device->id.'/mappings';
    $importer = app(BiometricAttendanceImporter::class);
    $importer->import($this->device, $importer->parse("007\t2026-11-08 09:00:00\t0\t1", 'Africa/Nairobi'));
    $this->postJson($path, ['device_user_id' => '007', 'employee_id' => $employee->id, 'replace' => false, 'effective_from' => '2026-01-01 00:00:00'])->assertOk();
    $importer->import($this->device, $importer->parse("007\t2026-11-08 10:00:00\t0\t1", 'Africa/Nairobi'));
    $this->postJson($path, ['device_user_id' => '007', 'employee_id' => null, 'replace' => false, 'effective_from' => '2026-11-08 06:30:00'])->assertStatus(422);
    $this->postJson($path, ['device_user_id' => '007', 'employee_id' => null, 'replace' => true, 'effective_from' => '2026-11-08 06:30:00'])->assertOk();
    expect(BiometricEmployeeMapping::first()->active_slot)->toBeNull();
    expect(BiometricAttendanceLog::orderBy('id')->pluck('employee_id')->all())->toBe([null, $employee->id]);
    $this->getJson('/hr/biometric-devices/'.$this->device->id.'/logs?draw=1&length=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('recordsTotal', 2);
});

test('device enrollment validates activation evidence and permitted protocol', function () {
    biometricGrant($this, ['can_create' => true, 'can_edit' => true]);
    $this->actingAs($this->user);
    $data = ['name' => 'New device', 'brand' => 'ZKTeco', 'model' => 'Unknown', 'serial_number' => 'NEW001', 'protocol' => 'iclock_attlog_v1', 'timezone' => 'Africa/Nairobi', 'is_active' => false, 'protocol_verified' => false];
    $this->postJson('/hr/biometric-devices', $data)->assertCreated();
    $this->postJson('/hr/biometric-devices', [...$data, 'serial_number' => 'NEW002', 'is_active' => true, 'protocol_verified' => true])->assertStatus(422);
    $this->postJson('/hr/biometric-devices', [...$data, 'serial_number' => 'NEW003', 'protocol' => 'tcp_pull'])->assertStatus(422);
    $this->postJson('/hr/biometric-devices', $data)->assertStatus(422);
    expect(BiometricDevice::count())->toBe(2);
});

test('historical PIN ownership resolves delayed punches and database forbids active conflicts', function () {
    $employee = biometricEmployee();
    $second = $employee->replicate();
    $second->employee_no = 'HR002';
    $second->save();
    BiometricEmployeeMapping::create(['device_id' => $this->device->id, 'device_user_id' => '007', 'employee_id' => $employee->id, 'effective_from' => '2026-01-01 00:00:00', 'ended_at' => '2026-06-01 00:00:00', 'active_slot' => null]);
    BiometricEmployeeMapping::create(['device_id' => $this->device->id, 'device_user_id' => '007', 'employee_id' => $second->id, 'effective_from' => '2026-06-01 00:00:00']);
    $importer = app(BiometricAttendanceImporter::class);
    $importer->import($this->device, $importer->parse("007\t2026-05-01 09:00:00\t0\t1\n007\t2026-07-01 09:00:00\t0\t1", 'Africa/Nairobi'));
    expect(BiometricAttendanceLog::orderBy('id')->pluck('employee_id')->all())->toBe([$employee->id, $second->id]);
    expect(fn () => BiometricEmployeeMapping::create(['device_id' => $this->device->id, 'device_user_id' => '007', 'employee_id' => $employee->id, 'effective_from' => '2026-07-01 00:00:00']))->toThrow(\Illuminate\Database\QueryException::class);
});

test('same second distinct punches survive while equivalent retries are deduplicated', function () {
    $importer = app(BiometricAttendanceImporter::class);
    $body = "007\t2026-11-08 09:00:00\t0\t1\n007\t2026-11-08 09:00:00\t1\t1\n007\t2026-11-08 09:00:00\t0\t2";
    $records = $importer->parse($body, 'Africa/Nairobi');
    expect($importer->import($this->device, $records))->toBe(3);
    expect($importer->import($this->device, $records))->toBe(0);
    expect(BiometricAttendanceLog::count())->toBe(3);
    expect(BiometricAttendanceLog::whereNull('employee_id')->count())->toBe(3);
});

test('heartbeat cadence is observed and invalid protocol data never advances last seen', function () {
    biometricRequest($this, 'GET', '/iclock/getrequest?SN=TEST001')->assertStatus(409);
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all')->assertOk();
    biometricRequest($this, 'GET', '/iclock/getrequest?SN=TEST001')->assertOk();
    $this->travel(80)->seconds();
    biometricRequest($this, 'GET', '/iclock/getrequest?SN=TEST001')->assertOk();
    expect($this->device->fresh()->heartbeatTimeout())->toBe(240);
    $last = $this->device->fresh()->last_seen_at->toISOString();
    $this->travel(20)->seconds();
    biometricRequest($this, 'POST', '/iclock/cdata?SN=TEST001&table=ATTLOG', 'invalid')->assertStatus(422);
    expect($this->device->fresh()->last_seen_at->toISOString())->toBe($last);
    $this->travel(241)->seconds();
    expect($this->device->fresh()->connection_status)->toBe('Offline');
});

test('communication errors log reason codes without secrets or payload contents', function () {
    \Illuminate\Support\Facades\Log::spy();
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all')->assertOk();
    biometricRequest($this, 'POST', '/iclock/cdata?SN=TEST001&table=BIODATA', 'SECRET_TEMPLATE')->assertStatus(400);
    \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->with('Biometric protocol rejected', ['device_id' => $this->device->id, 'reason' => 'unsupported_table']);
});

test('ADMS instructions withhold unusable public settings and never infer TLS from port 8081', function () {
    $settings = app(\App\Services\BiometricConnectionSettings::class);
    foreach (['http://localhost', 'http://erp.example.test:8081', 'https://192.168.88.110:8081', 'https://0.0.0.0:8081', 'https://erp.example.test/subdirectory', 'https://user:secret@erp.example.test', 'https://erp.example.test?token=secret'] as $url) {
        config(['biometric.server_url' => $url]);
        $result = $settings->describe();
        expect($result['settings_available'])->toBeFalse();
        expect($result['server_address'])->toBeNull();
        expect($result['server_port'])->toBeNull();
    }
    config(['biometric.server_url' => 'https://erp.example.test']);
    expect($settings->describe())->toMatchArray(['server_mode' => 'ADMS', 'enable_domain_name' => 'ON', 'server_address' => 'erp.example.test', 'server_port' => 443]);
    config(['biometric.server_url' => 'https://erp.example.test:8081']);
    expect($settings->describe()['server_port'])->toBe(8081);
    expect($settings->describe()['status'])->toContain('unverified');
    biometricGrant($this);
    $this->actingAs($this->user)->getJson('/hr/biometric-devices/'.$this->device->id)->assertOk()
        ->assertJsonPath('connection_instructions.server_mode', 'ADMS')->assertJsonPath('connection_instructions.server_port', 8081);
});

test('screenshot device import preserves unknown identity and never enables reception', function () {
    $this->seed(\Database\Seeders\HospitalBiometricDeviceSeeder::class);
    $device = BiometricDevice::where('name', 'Hospital ZKTeco Attendance Machine')->firstOrFail();
    expect($device->serial_number)->toBeNull();
    expect($device->model)->toBeNull();
    expect($device->is_active)->toBeFalse();
    expect($device->protocol_verified)->toBeFalse();
    expect($device->port)->toBe(4370);
    expect($device->observed_settings['adms_server_port'])->toBe(8081);
    expect($device->observed_settings)->not->toHaveKey('comm_key');
    $device->update(['serial_number' => 'REAL-SERIAL']);
    $this->seed(\Database\Seeders\HospitalBiometricDeviceSeeder::class);
    expect($device->fresh()->serial_number)->toBe('REAL-SERIAL');
    expect(BiometricDevice::where('name', $device->name)->count())->toBe(1);
});

test('administrative active state does not bypass verified identity requirements', function () {
    biometricGrant($this, ['can_create' => true]);
    $this->actingAs($this->user);
    $data = ['name' => 'Pending physical device', 'brand' => 'ZKTeco', 'protocol' => 'iclock_attlog_v1', 'timezone' => 'Africa/Nairobi', 'is_active' => false, 'protocol_verified' => false];
    $this->postJson('/hr/biometric-devices', $data)->assertCreated();
    $this->postJson('/hr/biometric-devices', [...$data, 'name' => 'Enabled pending device', 'is_active' => true])->assertCreated();
    $this->postJson('/hr/biometric-devices', [...$data, 'protocol_verified' => true])->assertUnprocessable()->assertJsonValidationErrors(['model', 'serial_number', 'firmware']);
    biometricRequest($this, 'GET', '/iclock/cdata?SN=8&options=all')->assertForbidden();
});

test('diagnostics explain pause missing enrollment and unmapped physical device without exposing secrets', function () {
    biometricGrant($this);
    config(['biometric.enabled' => false, 'biometric.server_url' => 'http://localhost']);
    $this->device->update(['serial_number' => null, 'model' => null, 'firmware' => null, 'protocol_verified' => false, 'client_certificate_sha256' => null, 'allowed_source_ip' => null]);
    $result = $this->actingAs($this->user)->getJson('/hr/biometric-devices/'.$this->device->id)->assertOk()->json('diagnostics');
    expect($result['real_connectivity'])->toBe('UNVERIFIED');
    foreach (['receiver','origin','serial_number','model','firmware','protocol','authentication','initialization','heartbeat','attendance','mapping'] as $code) {
        expect(collect($result['checks'])->firstWhere('code', $code)['status'])->toBe('BLOCKED');
    }
    expect($result['logs'])->toBe(0);
    expect($result['active_mappings'])->toBe(0);
    $this->get('/hr/biometric-devices')->assertOk()->assertSee('Receiver paused by configuration')->assertSee('No public HTTPS receiver origin configured');
});

test('an exact serial can be securely registered but duplicate and malformed serials are rejected', function () {
    biometricGrant($this, ['can_create' => true]);
    $this->actingAs($this->user);
    $data = ['name'=>'Exact serial fixture','brand'=>'ZKTeco','model'=>'Fixture','firmware'=>'Fixture','serial_number'=>'00AbC_123-XYZ','protocol'=>'iclock_attlog_v1','timezone'=>'Africa/Nairobi','is_active'=>true,'protocol_verified'=>true,'verification_evidence'=>'Synthetic only','allowed_source_ip'=>'127.0.0.1','client_certificate_sha256'=>str_repeat('c',64)];
    $this->postJson('/hr/biometric-devices', $data)->assertCreated();
    expect(BiometricDevice::where('name', $data['name'])->first()->serial_number)->toBe('00AbC_123-XYZ');
    $this->postJson('/hr/biometric-devices', $data)->assertUnprocessable()->assertJsonValidationErrors('serial_number');
    $this->postJson('/hr/biometric-devices', [...$data, 'serial_number'=>'not a serial'])->assertUnprocessable()->assertJsonValidationErrors('serial_number');
});

test('case-different User IDs never borrow another employee mapping', function () {
    $employee=biometricEmployee();
    BiometricEmployeeMapping::create(['device_id'=>$this->device->id,'device_user_id'=>'PINabc','employee_id'=>$employee->id,'effective_from'=>'2026-01-01 00:00:00']);
    $importer=app(BiometricAttendanceImporter::class);
    $importer->import($this->device, $importer->parse("pinabc\t2026-11-08 09:00:00\t0\t1", 'Africa/Nairobi'));
    expect(BiometricAttendanceLog::first()->employee_id)->toBeNull();
});

test('database failure rolls back the attendance batch and never acknowledges a successful sync', function () {
    biometricRequest($this, 'GET', '/iclock/cdata?SN=TEST001&options=all')->assertOk();
    DB::unprepared("CREATE TRIGGER fail_attendance BEFORE INSERT ON biometric_attendance_logs WHEN NEW.device_user_id = 'FAIL' BEGIN SELECT RAISE(ABORT, 'simulated storage failure'); END");
    biometricRequest($this, 'POST', '/iclock/cdata?SN=TEST001&table=ATTLOG', "007\t2026-11-08 09:00:00\t0\t1\nFAIL\t2026-11-08 09:00:01\t0\t1")->assertStatus(500);
    expect(BiometricAttendanceLog::count())->toBe(0);
    expect($this->device->fresh()->last_sync_at)->toBeNull();
});

test('paused receiver cannot leave a formerly seen device displayed online', function () {
    $this->device->update(['initialized_at'=>now(),'last_seen_at'=>now()]);
    expect($this->device->fresh()->connection_status)->toBe('Online');
    config(['biometric.enabled'=>false]);
    expect($this->device->fresh()->connection_status)->toBe('Offline');
});

test('local deployment uses a private ERP address without asking for public hosting or bypassing authentication', function () {
    config(['biometric.deployment_mode'=>'local','biometric.server_url'=>'http://192.168.10.199:8000']);
    $settings=app(\App\Services\BiometricConnectionSettings::class)->describe();
    expect($settings)->toMatchArray(['deployment_mode'=>'local','settings_available'=>true,'server_address'=>'192.168.10.199','server_port'=>8000,'enable_domain_name'=>'OFF']);
    biometricGrant($this);
    $this->actingAs($this->user)->get('/hr/biometric-devices')->assertOk()->assertSee('no public domain required');
    biometricRequest($this,'GET','/iclock/cdata?SN=TEST001&options=all','',['HTTPS'=>'off'])->assertForbidden();
    foreach(['http://localhost:8000','http://127.0.0.1:8000','http://0.0.0.0:8000','http://example.test:8000','http://169.254.2.1:8000'] as $url){
        config(['biometric.server_url'=>$url]);
        expect(app(\App\Services\BiometricConnectionSettings::class)->describe()['settings_available'])->toBeFalse();
    }
});

test('network test is permission controlled and never fakes device heartbeat', function () {
    biometricGrant($this, ['can_edit'=>true]);
    config(['biometric.deployment_mode'=>'local']);
    $this->device->update(['ip_address'=>'192.168.88.110','port'=>4370]);
    $probe=new class extends \App\Services\BiometricNetworkProbe {
        protected function connect(string $target) { return tmpfile(); }
    };
    $this->app->instance(\App\Services\BiometricNetworkProbe::class,$probe);
    $this->actingAs($this->user)->postJson('/hr/biometric-devices/'.$this->device->id.'/network-test')->assertOk()->assertJsonPath('status','REACHABLE')->assertJsonPath('adms_verified',false);
    expect($this->device->fresh()->last_seen_at)->toBeNull();
    expect($this->device->fresh()->last_sync_at)->toBeNull();
    Permission::where('group_id',$this->group->id)->update(['can_edit'=>false]);
    $this->postJson('/hr/biometric-devices/'.$this->device->id.'/network-test')->assertForbidden();
});

test('network probe refuses arbitrary public loopback hostnames and ports without connecting', function () {
    config(['biometric.deployment_mode'=>'local']);
    $probe=new class extends \App\Services\BiometricNetworkProbe {
        protected function connect(string $target) { throw new \RuntimeException('Must not connect'); }
    };
    foreach([['127.0.0.1',4370],['8.8.8.8',4370],['example.test',4370],['192.168.88.110',3306]] as [$ip,$port]){
        $this->device->ip_address=$ip;$this->device->port=$port;
        expect($probe->test($this->device)['status'])->toBe('BLOCKED');
    }
});

test('mapping errors are explicit and an empty save never creates a mapping', function () {
    biometricGrant($this,['can_edit'=>true]);
    $this->actingAs($this->user)->postJson('/hr/biometric-devices/'.$this->device->id.'/mappings',['replace'=>false])->assertUnprocessable()->assertJsonValidationErrors(['device_user_id','effective_from','employee_id']);
    expect(BiometricEmployeeMapping::count())->toBe(0);
});

test('historical read and progress are restricted to device editors', function () {
    biometricGrant($this);
    $this->actingAs($this->user)->postJson('/hr/biometric-devices/'.$this->device->id.'/read-attendance')->assertForbidden();
    $this->getJson('/hr/biometric-devices/'.$this->device->id.'/read-progress')->assertForbidden();
});

test('monthly read response exposes SDK import counts without claiming an ADMS heartbeat', function () {
    biometricGrant($this,['can_edit'=>true]);
    \Illuminate\Support\Facades\Artisan::shouldReceive('call')->once()->with('biometric:read-attendance',['device'=>$this->device->id])->andReturn(0);
    \Illuminate\Support\Facades\Artisan::shouldReceive('output')->once()->andReturn(json_encode(['received'=>274,'inserted'=>0,'duplicates'=>274,'method'=>'ReadTimeGLogData']));
    $this->actingAs($this->user)->postJson('/hr/biometric-devices/'.$this->device->id.'/read-attendance')->assertOk()->assertJsonPath('summary.method','ReadTimeGLogData')->assertJsonPath('summary.duplicates',274)->assertJsonMissingPath('pending');
    expect(BiometricAttendanceLog::count())->toBe(0);
    expect($this->device->fresh()->last_sync_at)->toBeNull();
});

test('successful local SDK evidence is distinguished from unverified ADMS', function () {
    biometricGrant($this);
    config(['biometric.deployment_mode'=>'local','biometric.enabled'=>false]);
    $this->device->update(['observed_settings'=>['last_monthly_sdk_read'=>['at'=>now()->toISOString(),'received'=>274,'method'=>'ReadTimeGLogData']]]);
    $this->actingAs($this->user)->get('/hr/biometric-devices')->assertOk()->assertSee('Local monthly attendance read verified')->assertSee('Local SDK verified');
    $this->getJson('/hr/biometric-devices/'.$this->device->id)->assertOk()->assertJsonPath('diagnostics.real_connectivity','LOCAL SDK VERIFIED; ADMS PUSH UNVERIFIED');
    expect($this->device->fresh()->last_seen_at)->toBeNull();
});

test('device-user staging preserves employees and mappings and is idempotent', function () {
    $employee=biometricEmployee();
    $document=['device_identity'=>['serial_number'=>'TEST001','model'=>'Fixture model','firmware'=>'Fixture version','status'=>'ZKTECO_SESSION_VERIFIED'],'users'=>[['device_user_id'=>'007','name'=>'Fixture User']]];
    $import=app(\App\Services\BiometricUserDirectoryImport::class);
    expect($import->import($this->device,$document))->toBe(1);
    expect($import->import($this->device,$document))->toBe(1);
    expect(\App\Models\BiometricDeviceUser::count())->toBe(1);
    expect(Employee::count())->toBe(1);
    expect($employee->fresh()->first_name)->toBe('Synthetic');
    expect(BiometricEmployeeMapping::count())->toBe(0);
    expect($this->device->fresh()->last_seen_at)->toBeNull();
    biometricGrant($this);
    $this->actingAs($this->user)->getJson('/hr/biometric-devices/'.$this->device->id.'/users?draw=1')->assertOk()->assertJsonPath('data.0.device_user_id','007')->assertJsonPath('data.0.name','Fixture User');
});

test('staging refuses wrong device serial and credential fields', function () {
    $import=app(\App\Services\BiometricUserDirectoryImport::class);
    $document=['device_identity'=>['serial_number'=>'OTHER','model'=>'Fixture','firmware'=>'Fixture','status'=>'ZKTECO_SESSION_VERIFIED'],'users'=>[['device_user_id'=>'7','name'=>'Fixture']]];
    expect(fn()=>$import->import($this->device,$document))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $document['device_identity']['serial_number']='TEST001';
    $document['users'][0]['password']='must not persist';
    expect(fn()=>$import->import($this->device,$document))->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(\App\Models\BiometricDeviceUser::count())->toBe(0);
});

test('historical import deduplicates actual-format records without inventing ADMS heartbeat', function () {
    $document=['device_identity'=>['serial_number'=>'TEST001','status'=>'ZKTECO_SESSION_VERIFIED'],'device_count'=>2,'records'=>[
        ['device_user_id'=>'007','local_timestamp'=>'2026-11-08 09:00:00','state_code'=>'0','verification_method'=>'1','work_code'=>''],
        ['device_user_id'=>'007','local_timestamp'=>'2026-11-08 09:00:01','state_code'=>'1','verification_method'=>'1','work_code'=>''],
    ]];
    $service=app(\App\Services\BiometricHistoricalImport::class);
    expect($service->import($this->device,$document))->toBe(['received'=>2,'inserted'=>2,'duplicates'=>0]);
    expect($service->import($this->device,$document))->toBe(['received'=>2,'inserted'=>0,'duplicates'=>2]);
    expect(BiometricAttendanceLog::count())->toBe(2);
    expect($this->device->fresh()->last_seen_at)->toBeNull();
    expect($this->device->fresh()->last_sync_at)->not->toBeNull();
    expect(BiometricAttendanceLog::whereNull('employee_id')->count())->toBe(2);
});

test('incomplete or serial-mismatched history never imports partial logs', function () {
    $service=app(\App\Services\BiometricHistoricalImport::class);
    $document=['device_identity'=>['serial_number'=>'TEST001','status'=>'ZKTECO_SESSION_VERIFIED'],'device_count'=>1,'records'=>[]];
    expect(fn()=>$service->import($this->device,$document))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    $document['device_count']=0;$document['device_identity']['serial_number']='OTHER';
    expect(fn()=>$service->import($this->device,$document))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
    expect(BiometricAttendanceLog::count())->toBe(0);
});

test('historical imports include only the current device-local calendar month', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-08 12:00:00','Africa/Nairobi'));
    $records=[];
    foreach(['2026-10-31 23:59:59','2026-11-01 00:00:00','2026-11-30 23:59:59','2026-12-01 00:00:00'] as $stamp){
        $records[]=['device_user_id'=>'007','local_timestamp'=>$stamp,'state_code'=>'0','verification_method'=>'1','work_code'=>''];
    }
    $document=['device_identity'=>['serial_number'=>'TEST001','status'=>'ZKTECO_SESSION_VERIFIED'],'device_count'=>4,'records'=>$records];
    $summary=app(\App\Services\BiometricHistoricalImport::class)->import($this->device,$document);
    expect($summary)->toBe(['received'=>2,'inserted'=>2,'duplicates'=>0,'outside_month_skipped'=>2]);
    expect(BiometricAttendanceLog::orderBy('device_local_timestamp')->pluck('device_local_timestamp')->all())->toBe(['2026-11-01 00:00:00','2026-11-30 23:59:59']);
});

test('present absent counts use unique mapped employee dates and keep today pending', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-08 12:00:00','Africa/Nairobi'));
    $employee=biometricEmployee();$other=$employee->replicate();$other->employee_no='HR002';$other->save();
    BiometricEmployeeMapping::create(['device_id'=>$this->device->id,'device_user_id'=>'007','employee_id'=>$employee->id,'effective_from'=>'2026-01-01 00:00:00']);
    $service=app(BiometricAttendanceImporter::class);
    $service->import($this->device,$service->parse("007\t2026-11-07 09:00:00\t0\t1\n007\t2026-11-07 17:00:00\t1\t1",'Africa/Nairobi'));
    biometricGrant($this);
    $url='/hr/biometric-devices/'.$this->device->id.'/presence?from=2026-11-07&to=2026-11-08&workweek=every_day&population=all_active&data_complete=1';
    $this->actingAs($this->user)->getJson($url)->assertOk()->assertJsonPath('summary.employees',2)->assertJsonPath('summary.present_days',1)->assertJsonPath('summary.absent_days',1)->assertJsonPath('summary.pending_days',2)->assertJsonPath('daily.0.present',1)->assertJsonPath('daily.0.absent',1);
    $this->getJson(str_replace('data_complete=1','data_complete=0',$url))->assertOk()->assertJsonPath('summary.absent_days',0)->assertJsonPath('summary.pending_days',3);
});

test('incremental read windows overlap successful cursors and reset at month boundary', function () {
    $window=app(\App\Services\BiometricReadWindow::class);
    $end=\Carbon\CarbonImmutable::parse('2026-11-08 16:00:00','Africa/Nairobi');
    expect($window->start($this->device,$end)->format('Y-m-d H:i:s'))->toBe('2026-11-01 00:00:00');
    $this->device->observed_settings=['last_monthly_sdk_read'=>['range_end'=>'2026-11-08 15:00:00']];
    expect($window->start($this->device,$end)->format('Y-m-d H:i:s'))->toBe('2026-11-08 14:55:00');
    expect($window->start($this->device,$end->addMonth())->format('Y-m-d H:i:s'))->toBe('2026-12-01 00:00:00');
});

test('imported staff appear in grouped reports with presence and pending HR absences', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-08 12:00:00','Africa/Nairobi'));
    $employee=Employee::create(['employee_no'=>'0073','first_name'=>'Imported Staff','employment_status'=>'pending_hr']);
    BiometricEmployeeMapping::create(['device_id'=>$this->device->id,'device_user_id'=>'0073','employee_id'=>$employee->id,'effective_from'=>'2026-01-01 00:00:00']);
    $service=app(BiometricAttendanceImporter::class);
    $service->import($this->device,$service->parse("0073\t2026-11-07 09:00:00\t0\t1\n0073\t2026-11-07 17:00:00\t1\t1",'Africa/Nairobi'));
    $report=app(\App\Services\BiometricPresenceReport::class)->build(new \Illuminate\Http\Request(['from'=>'2026-11-06','to'=>'2026-11-08','workweek'=>'every_day','population'=>'all_registered','data_complete'=>true]),$this->device);
    expect($report['employees'])->toHaveCount(1);
    expect($report['employees'][0]['hr_status'])->toBe('Pending HR details');
    expect($report['summary']['present_days'])->toBe(1)->and($report['summary']['absent_days'])->toBe(0)->and($report['summary']['pending_days'])->toBe(2);
    expect($employee->fresh()->employment_status)->toBe('pending_hr');
});

test('unmatched events prevent false absence and future dates or missing rules are rejected', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-08 12:00:00','Africa/Nairobi'));
    biometricEmployee();
    $service=app(BiometricAttendanceImporter::class);$service->import($this->device,$service->parse("UNKNOWN\t2026-11-07 09:00:00\t0\t1",'Africa/Nairobi'));
    biometricGrant($this);$this->actingAs($this->user);
    $url='/hr/biometric-devices/'.$this->device->id.'/presence?from=2026-11-07&to=2026-11-07&workweek=every_day&population=all_active&data_complete=1';
    $this->getJson($url)->assertOk()->assertJsonPath('summary.unmatched_events',1)->assertJsonPath('summary.absent_days',0)->assertJsonPath('summary.pending_days',1);
    $this->getJson(str_replace('to=2026-11-07','to=2026-11-09',$url))->assertUnprocessable();
    $this->getJson('/hr/biometric-devices/'.$this->device->id.'/presence')->assertUnprocessable();
    Permission::where('group_id',$this->group->id)->update(['can_view'=>false]);$this->getJson($url)->assertForbidden();
});

test('presence report excludes dates before hire and respects explicit calendar rules', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-10 12:00:00','Africa/Nairobi'));
    $employee=biometricEmployee();$employee->update(['hire_date'=>'2026-11-08']);biometricGrant($this);
    $url='/hr/biometric-devices/'.$this->device->id.'/presence?from=2026-11-07&to=2026-11-09&workweek=every_day&population=all_active&data_complete=1';
    $this->actingAs($this->user)->getJson($url)->assertOk()->assertJsonPath('summary.expected_days',2)->assertJsonPath('summary.absent_days',2)->assertJsonPath('summary.excluded_days',1);
    $this->getJson(str_replace('workweek=every_day','workweek=weekdays',$url))->assertOk()->assertJsonPath('summary.expected_days',1)->assertJsonPath('summary.absent_days',1);
});

test('standalone attendance report is a separate HR submenu with inclusive selected dates', function () {
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-10 12:00:00','Africa/Nairobi'));
    biometricGrant($this);biometricEmployee();
    $this->seed(\Database\Seeders\AttendanceReportMenuSeeder::class);
    $this->seed(\Database\Seeders\AttendanceReportMenuSeeder::class);
    $menu=Submenu::where('route_name','hr.attendance-reports.index')->firstOrFail();
    expect($menu->menu_id)->toBe($this->submenu->menu_id);
    expect(Submenu::where('route_name','hr.attendance-reports.index')->count())->toBe(1);
    expect(Permission::where('submenu_id',$menu->id)->count())->toBe(1);
    $this->actingAs($this->user)->get('/hr/attendance-reports')->assertOk()->assertSee('From date')->assertSee('To date');
    $this->get('/hr/attendance-reports?generate=1&device_id='.$this->device->id.'&from=2026-11-07&to=2026-11-08&data_complete=1')->assertOk()->assertViewHas('result',fn($r)=>$r['summary']['expected_days']===2&&$r['summary']['absent_days']===2)->assertSee('DR. SUMAIT HOSPITAL')->assertSee('Print / PDF')->assertDontSee('Daily headcount')->assertDontSee('jquery.dataTables')->assertSee('Total');
    Permission::where('submenu_id',$menu->id)->update(['can_view'=>false]);
    $this->get('/hr/attendance-reports')->assertForbidden();
});

test('Employees module maps existing staff and explicitly reconciles only unmatched eligible punches', function () {
    $employee=biometricEmployee();
    $employeesMenu=Submenu::where('route_name','employees.index')->firstOrFail();
    Permission::create(['group_id'=>$this->group->id,'submenu_id'=>$employeesMenu->id,'can_view'=>true,'can_edit'=>true]);
    \App\Models\BiometricDeviceUser::create(['device_id'=>$this->device->id,'device_user_id'=>'007','name'=>'Device Name','last_read_at'=>now()]);
    $importer=app(BiometricAttendanceImporter::class);
    $importer->import($this->device,$importer->parse("007\t2026-10-30 09:00:00\t0\t1\n007\t2026-11-02 09:00:00\t0\t1",'Africa/Nairobi'));
    $this->actingAs($this->user)->getJson('/employees/'.$employee->id.'/biometric-mapping')->assertOk()->assertJsonPath('employee.employee_no','HR001');
    $payload=['device_id'=>$this->device->id,'device_user_id'=>'007','effective_from'=>'2026-11-01 00:00:00','reconcile'=>true];
    $this->postJson('/employees/'.$employee->id.'/biometric-mapping',$payload)->assertOk()->assertJsonPath('resolved_logs',1);
    expect(Employee::count())->toBe(1);
    expect(BiometricAttendanceLog::orderBy('id')->pluck('employee_id')->all())->toBe([null,$employee->id]);
    $this->postJson('/employees/'.$employee->id.'/biometric-mapping',$payload)->assertOk()->assertJsonPath('resolved_logs',0);
    $other=$employee->replicate();$other->employee_no='HR002';$other->save();
    $this->postJson('/employees/'.$other->id.'/biometric-mapping',$payload)->assertUnprocessable();
    $this->postJson('/employees/'.$employee->id.'/biometric-mapping',[...$payload,'device_user_id'=>'UNKNOWN'])->assertUnprocessable();
});

test('biometric-edit permission alone cannot change Employees-module mappings', function () {
    $employee=biometricEmployee();biometricGrant($this,['can_edit'=>true]);
    $this->actingAs($this->user)->getJson('/employees/'.$employee->id.'/biometric-mapping')->assertForbidden();
    $this->postJson('/employees/'.$employee->id.'/biometric-mapping',[])->assertForbidden();
});

