<?php

// Explicit, opt-in integration probe. All fixtures live in a new disposable MySQL database.
use App\Models\ClinicalNote;
use App\Models\Consultation;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Group;
use App\Models\InpatientAdmission;
use App\Models\InpatientBedAssignment;
use App\Models\JournalEntry;
use App\Models\Patient;
use App\Models\Room;
use App\Models\User;
use App\Services\Inpatient\AdmissionService;
use App\Services\Inpatient\RoomManagementService;
use Database\Seeders\InpatientMenuSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$worker = ($argv[1] ?? '') === 'worker';
$database = $worker ? ($argv[2] ?? '') : 'sumait_ipd_probe_'.bin2hex(random_bytes(5));
if (! preg_match('/^sumait_ipd_probe_[a-f0-9]{10}$/D', $database)) {
    throw new RuntimeException('Invalid isolated probe database name.');
}
$original = DB::connection('mysql');
if (! $worker) {
    $original->statement('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}
$connection = config('database.connections.mysql');
$connection['database'] = $database;
config(['database.connections.ipd_probe' => $connection, 'database.default' => 'ipd_probe', 'cache.default' => 'array']);
DB::purge('ipd_probe');

if ($worker) {
    [$scenario, $actor, $roomId, $bedId, $noteId] = array_slice($argv, 3);
    DB::table('probe_signals')->insert(['barrier_key' => 'ready-'.$scenario.'-'.$actor]);
    $deadline = microtime(true) + 25;
    while (! DB::table('probe_signals')->where('barrier_key', 'go-'.$scenario)->exists()) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Probe barrier timed out.');
        }
        usleep(20000);
    }
    try {
        $user = User::findOrFail((int) $actor);
        $room = Room::findOrFail((int) $roomId);
        if ($scenario === 'capacity') {
            app(RoomManagementService::class)->saveBed($user, $room, ['bed_code' => 'RACE-'.$actor, 'bed_number' => 'RACE-'.$actor, 'status' => 'available']);
        } else {
            app(AdmissionService::class)->admit($user, ClinicalNote::findOrFail((int) $noteId), ['request_key' => (string) Str::uuid(), 'room_id' => $room->id, 'bed_id' => (int) $bedId,
                'department_id' => 1, 'attending_doctor_id' => 1, 'admission_date' => now()->toDateTimeString(), 'admission_type' => 'referral']);
        }
        echo json_encode(['result' => 'succeeded']);
    } catch (HttpException $e) {
        echo json_encode(['result' => 'rejected', 'status' => $e->getStatusCode(), 'message' => $e->getMessage()]);
    }
    exit;
}

try {
    foreach (glob($root.'/database/migrations/2026_10_2[123]_*.php') as $path) {
        (require $path)->up();
    }
    foreach (['2026_11_04_140000_create_clinical_workspace.php', '2026_12_08_180000_create_inpatient_foundation.php', '2026_12_21_130000_add_secondary_doctor_to_inpatient_admissions.php', '2026_12_21_140000_allow_direct_inpatient_admission.php', '2026_12_21_150000_add_inpatient_intake_details.php', '2026_12_21_160000_add_inpatient_admission_deposit.php', '2026_12_22_140000_link_service_orders_to_admissions.php', '2026_12_22_160000_create_nursing_workspace.php'] as $file) {
        (require $root.'/database/migrations/'.$file)->up();
    }
    DB::statement('CREATE TABLE probe_signals (barrier_key VARCHAR(80) PRIMARY KEY) ENGINE=InnoDB');
    $group = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    $users = collect([1, 2])->map(fn ($n) => User::create(['username' => 'isolated-ipd-'.$n, 'password' => 'test', 'group_id' => $group->id, 'is_active' => true]));
    app(InpatientMenuSeeder::class)->run();
    foreach (['job_types', 'job_functions', 'branches', 'designations'] as $table) {
        DB::table($table)->insert($table === 'job_types' ? ['name' => 'Test'] : ['code' => 'TEST', 'name' => 'Test']);
    }
    Department::create(['code' => 'TEST', 'name' => 'Isolated Test', 'department_type' => 'clinical', 'has_admission' => true, 'has_consultation' => true, 'is_active' => true]);
    $employee = Employee::create(['employee_no' => 'TEST', 'first_name' => 'Isolated', 'sex' => 'female', 'phone' => '0', 'department_id' => 1, 'job_type_id' => 1, 'job_function_id' => 1, 'branch_id' => 1, 'designation_id' => 1, 'employment_status' => 'active']);
    Doctor::create(['employee_id' => $employee->id, 'consultation_fee' => 0, 'is_active' => true]);
    $results = [];
    foreach (['same-bed', 'exclusive-room', 'capacity'] as $scenario) {
        $service = app(RoomManagementService::class);
        $room = $service->saveRoom($users[0], ['room_code' => $scenario, 'room_number' => $scenario, 'room_type' => 'shared', 'maximum_beds' => $scenario === 'exclusive-room' ? 2 : 1,
            'billing_basis' => $scenario === 'exclusive-room' ? 'per_room' : 'per_bed', 'base_rate' => '10.00', 'exclusive_occupancy' => $scenario === 'exclusive-room', 'status' => 'active']);
        $beds = [];
        if ($scenario !== 'capacity') {
            $beds[] = $service->saveBed($users[0], $room, ['bed_code' => $scenario.'-1', 'bed_number' => '1', 'status' => 'available']);
            if ($scenario === 'exclusive-room') {
                $beds[] = $service->saveBed($users[0], $room, ['bed_code' => $scenario.'-2', 'bed_number' => '2', 'status' => 'available']);
            }
        }
        $processes = [];
        foreach ($users as $index => $user) {
            $patient = Patient::create(['uhid' => 'IPD'.str_pad((string) (Patient::count() + 1), 7, '0', STR_PAD_LEFT), 'first_name' => 'Isolated Test', 'gender' => 'female', 'is_active' => true]);
            $visit = Consultation::create(['consultation_no' => $scenario.'-'.$index, 'patient_id' => $patient->id, 'doctor_id' => 1, 'consultation_date' => now()->subMinute(), 'consultation_fee' => 0, 'discount_amount' => 0, 'visit_type' => 'first_visit', 'status' => 'completed', 'registered_by' => $user->id]);
            $note = ClinicalNote::create(['consultation_id' => $visit->id, 'document' => ['refer_admission' => true, 'department_id' => 1, 'priority' => 'routine', 'admission_reason' => 'Isolated concurrency test'],
                'version' => 1, 'finalized_at' => now()->subSeconds(10), 'finalized_by' => $user->id, 'updated_by' => $user->id, 'created_at' => now()->subMinute()]);
            $process = new Process([PHP_BINARY, __FILE__, 'worker', $database, $scenario, (string) $user->id, (string) $room->id, (string) ($beds[$index]->id ?? $beds[0]->id ?? 0), (string) $note->id], $root);
            $process->setTimeout(45)->start();
            $processes[] = $process;
        }
        $deadline = microtime(true) + 30;
        while (DB::table('probe_signals')->where('barrier_key', 'like', 'ready-'.$scenario.'-%')->count() < 2) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException('Worker readiness timeout: '.implode(' ', array_map(fn ($p) => $p->getErrorOutput(), $processes)));
            }
            usleep(20000);
        }
        DB::table('probe_signals')->insert(['barrier_key' => 'go-'.$scenario]);
        $outcomes = [];
        foreach ($processes as $process) {
            $process->wait();
            if (! $process->isSuccessful()) {
                throw new RuntimeException('Probe worker failed: '.$process->getErrorOutput().$process->getOutput());
            }
            try {
                $outcomes[] = json_decode(trim($process->getOutput()), true, flags: JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new RuntimeException('Invalid probe worker output: '.$process->getOutput().' '.$process->getErrorOutput(), previous: $e);
            }
        }
        $passed = count(array_filter($outcomes, fn ($r) => $r['result'] === 'succeeded')) === 1 && count(array_filter($outcomes, fn ($r) => $r['result'] === 'rejected' && $r['status'] === 422)) === 1;
        if ($scenario === 'capacity') {
            $passed = $passed && $room->beds()->count() === 1;
        } else {
            $passed = $passed && InpatientBedAssignment::where('room_id', $room->id)->whereNull('released_at')->count() === 1;
        }
        $results[$scenario] = ['passed' => $passed, 'outcomes' => $outcomes];
    }
    $report = ['isolated_mysql' => true, 'results' => $results, 'journals_created' => JournalEntry::count(), 'admissions' => InpatientAdmission::count(), 'active_assignments' => InpatientBedAssignment::whereNull('released_at')->count()];
    echo json_encode($report, JSON_PRETTY_PRINT);
    file_put_contents($root.'/storage/app/inpatient-concurrency-result.json', json_encode($report, JSON_PRETTY_PRINT));
    if (collect($results)->contains(fn ($r) => ! $r['passed'])) {
        throw new RuntimeException('A concurrency invariant failed.');
    }
} finally {
    if (isset($processes)) {
        foreach ($processes as $process) {
            if ($process->isRunning()) {
                $process->stop(1);
            }
        }
    }
    DB::disconnect('ipd_probe');
    // Only the exact disposable database generated above can be removed.
    $original->statement('DROP DATABASE `'.$database.'`');
}
