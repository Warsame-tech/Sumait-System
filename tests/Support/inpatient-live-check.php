<?php

// Read-only smoke check of the installed application. Never creates an admission or fixture.
use App\Models\Patient;
use App\Models\User;
use App\Services\Inpatient\InpatientDirectory;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config(['session.driver' => 'array', 'cache.default' => 'array']);
set_exception_handler(function (Throwable $error): void {
    $result = ['passed' => false, 'checked_at' => now()->toIso8601String(), 'failure' => $error->getMessage()];
    file_put_contents(storage_path('app/inpatient-live-check-latest.json'), json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    fwrite(STDERR, 'Read-only inpatient check failed: '.$error->getMessage().PHP_EOL);
    exit(1);
});

$tables = ['patients', 'doctors', 'departments', 'employees', 'consultations', 'clinical_notes', 'clinical_orders',
    'accounting_settings', 'journal_entries', 'journal_entry_lines', 'inventory_movements', 'pharmacy_sales', 'users',
    'menus', 'submenus', 'permissions', 'rooms', 'beds', 'room_charging_policies', 'room_charging_policy_rules',
    'inpatient_admissions', 'inpatient_bed_assignments'];
$snapshot = function () use ($tables): array {
    $result = [];
    foreach ($tables as $table) {
        if (Schema::hasTable($table)) {
            $rows = DB::table($table)->orderBy('id')->get();
            $result[$table] = ['count' => $rows->count(), 'digest' => hash('sha256', $rows->toJson())];
        }
    }

    return $result;
};
$before = $snapshot();
$user = User::where('username', 'admin')->where('is_active', true)->firstOrFail();
Auth::setUser($user);
$kernel = $app->make(HttpKernel::class);
$checks = [];
$get = function (string $url, bool $json = false, bool $ajax = false) use ($kernel, &$checks): Response {
    $server = $json ? ['HTTP_ACCEPT' => 'application/json'] : [];
    if ($ajax) $server['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
    $request = Request::create($url, 'GET', server: $server);
    $response = $kernel->handle($request);
    $checks[$url] = $response->getStatusCode();

    return $response;
};
foreach (['dashboard', 'rooms', 'policies', 'current'] as $page) {
    $response = $get('/inpatient/'.$page);
    if ($response->getStatusCode() !== 200 || str_contains($response->getContent(), 'data-referral-admit')
        || str_contains($response->getContent(), 'id="ipdAdmit"')) {
        throw new RuntimeException('Inpatient read-only page check failed: '.$page.' ('.$response->getStatusCode().').');
    }
}
foreach (['/inpatient/requests', '/inpatient/admissions', '/inpatient/requests/1', '/inpatient/admissions/1'] as $retiredUrl) {
    if ($get($retiredUrl)->getStatusCode() !== 404) {
        throw new RuntimeException('Retired inpatient page is still accessible: '.$retiredUrl);
    }
}
$patient = Patient::orderBy('id')->firstOrFail();
$response = $get('/patients');
if ($response->getStatusCode() !== 200 || ! str_contains($response->getContent(), 'inpatient-admission')
    || str_contains($response->getContent(), 'patient-admission.js')) {
    throw new RuntimeException('Patient Directory admission control did not render.');
}
$rowsResponse = $get('/patients?length=100', true, true);
$directoryRows = json_decode($rowsResponse->getContent(), true, flags: JSON_THROW_ON_ERROR);
if ($rowsResponse->getStatusCode() !== 200 || !isset($directoryRows['data'])) throw new RuntimeException('Patient Directory JSON did not load.');
foreach ($directoryRows['data'] as $row) {
    $activeNumber = \App\Models\InpatientAdmission::where('patient_id', $row['id'])->where('status', 'active')->value('admission_number');
    if (($row['is_admitted'] ?? null) !== (bool) $activeNumber || ($row['active_admission_number'] ?? null) !== $activeNumber) {
        throw new RuntimeException('Patient Directory admission status does not match the active stay.');
    }
}
$admittedPatient = Patient::whereIn('id', \App\Models\InpatientAdmission::where('status', 'active')->select('patient_id'))->first();
if ($admittedPatient) {
    foreach (['/patients/'.$admittedPatient->id.'/opd-services', '/patients/consultation?patient_id='.$admittedPatient->id] as $blockedUrl) {
        $blockedResponse = $get($blockedUrl);
        if ($blockedResponse->getStatusCode() !== 409 || !str_contains($blockedResponse->getContent(), 'Patient Currently Admitted')) {
            throw new RuntimeException('An admitted patient can still open an outpatient service.');
        }
    }
    $stayHistoryResponse = $get('/patients/'.$admittedPatient->id.'/history');
    if ($stayHistoryResponse->getStatusCode() !== 200 || !str_contains($stayHistoryResponse->getContent(), 'Bed Charge (USD, estimate)')
        || !str_contains($stayHistoryResponse->getContent(), 'Length of stay') || !str_contains($stayHistoryResponse->getContent(), 'Admission Services &amp; Amount Due')
        || str_contains($stayHistoryResponse->getContent(), 'All patient visits · original bill / request references')) {
        throw new RuntimeException('Patient History bed-charge and stay-duration summary did not render.');
    }
}
$response = $get('/patients/'.$patient->id.'/inpatient-admission/create');
if (!in_array($response->getStatusCode(), [200, 422], true)
    || ($response->getStatusCode() === 200 && (!str_contains($response->getContent(), 'View bed map') || !str_contains($response->getContent(), 'patient-admission.js')))) {
    throw new RuntimeException('Dedicated patient admission page did not render.');
}
$response = $get('/patients/'.$patient->id.'/history');
if ($response->getStatusCode() !== 200 || str_contains($response->getContent(), 'patient-admission.js')) {
    throw new RuntimeException('Patient History should display details without an admission form.');
}
$response = $get('/patients/'.$patient->id.'/inpatient-admission', true);
$contextStatus = $response->getStatusCode();
$context = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
if (! in_array($contextStatus, [200, 422], true)) {
    throw new RuntimeException('Patient admission diagnostics returned '.$contextStatus.'.');
}
if ($contextStatus === 200) {
    foreach ($context['doctors'] ?? [] as $doctor) {
        $storedDepartment = \App\Models\Doctor::findOrFail($doctor['id'])->employee->department_id;
        if (!array_key_exists('department_id', $doctor) || (int) $doctor['department_id'] !== (int) $storedDepartment) {
            throw new RuntimeException('Admission doctor department metadata does not match Employee Master.');
        }
    }
}
$availablePatient = Patient::where('is_active', true)->whereNotIn('id', \App\Models\InpatientAdmission::where('status', 'active')->select('patient_id'))->first();
if ($availablePatient) {
    $pageResponse = $get('/patients/'.$availablePatient->id.'/inpatient-admission/create');
    if ($pageResponse->getStatusCode() !== 200 || !str_contains($pageResponse->getContent(), 'Deposit received (USD)')
        || !str_contains($pageResponse->getContent(), 'Admission Time (EAT)') || !str_contains($pageResponse->getContent(), 'Company sponsored')
        || !str_contains($pageResponse->getContent(), 'data-hospital-clock')) {
        throw new RuntimeException('Complete admission fields or EAT clock did not render.');
    }
    $newContextResponse = $get('/patients/'.$availablePatient->id.'/inpatient-admission', true);
    $newContext = json_decode($newContextResponse->getContent(), true, flags: JSON_THROW_ON_ERROR);
    if ($newContextResponse->getStatusCode() !== 200 || !isset($newContext['payment']['receipt_accounts'], $newContext['billing_rooms'])) {
        throw new RuntimeException('Admission payment and billing-room context failed.');
    }
}
$after = $snapshot();
if ($before !== $after) {
    throw new RuntimeException('A monitored hospital table changed during the read-only smoke check.');
}
$result = [
    'passed' => true, 'checked_at' => now()->toIso8601String(), 'timezone' => config('app.timezone'),
    'connection_port' => (int) config('database.connections.mysql.port'),
    'application_routes' => $checks, 'patient_form_context_status' => $contextStatus,
    'doctor_department_metadata_verified' => $contextStatus === 200,
    'patient_form_diagnostic' => $contextStatus === 422 ? ($context['message'] ?? null) : 'Authorized admission form available; doctor referral is optional.',
    'hospital_tables_unchanged' => true, 'counts' => array_map(fn ($entry) => $entry['count'], $after),
    'complete_admission_page_verified' => (bool) $availablePatient,
    'directory_active_admission_status_verified' => true,
    'admitted_patient_outpatient_pages_blocked' => (bool) $admittedPatient,
    'patient_history_stay_charges_verified' => (bool) $admittedPatient,
    'deposit_account_configured' => $newContext['payment']['deposit_account_configured'] ?? null,
    'configured_receipt_account_count' => count($newContext['payment']['receipt_accounts'] ?? []),
    'receipt_account_scope' => $newContext['payment']['receipt_scope'] ?? null,
    'eligible_pending_referrals' => app(InpatientDirectory::class)->referrals()->whereDoesntHave('inpatientAdmission')->count(),
];
file_put_contents(storage_path('app/inpatient-live-check.json'), json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
file_put_contents(storage_path('app/inpatient-live-check-latest.json'), json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
