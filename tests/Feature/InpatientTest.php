<?php

use App\Models\AccountingAuditLog;
use App\Models\Bed;
use App\Models\ClinicalNote;
use App\Models\ClinicalTerm;
use App\Models\Consultation;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Employee;
use App\Models\Group;
use App\Models\InpatientAdmission;
use App\Models\InpatientBedAssignment;
use App\Models\JournalEntry;
use App\Models\Menu;
use App\Models\Patient;
use App\Models\Permission;
use App\Models\Room;
use App\Models\RoomChargingPolicy;
use App\Models\Submenu;
use App\Models\User;
use App\Services\Inpatient\AdmissionService;
use App\Services\Inpatient\ChargingPolicyService;
use App\Services\Inpatient\InpatientDirectory;
use App\Services\Inpatient\RoomChargeCalculator;
use App\Services\Inpatient\RoomManagementService;
use Carbon\CarbonImmutable;
use Database\Seeders\InpatientMenuSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'cache.default' => 'array', 'app.timezone' => 'Africa/Mogadishu']);
    DB::purge('sqlite');
    foreach (glob(database_path('migrations/2026_10_2[123]_*.php')) as $path) {
        (require $path)->up();
    }
    foreach (['2026_11_04_140000_create_clinical_workspace.php', '2026_12_08_180000_create_inpatient_foundation.php', '2026_12_21_130000_add_secondary_doctor_to_inpatient_admissions.php', '2026_12_21_140000_allow_direct_inpatient_admission.php', '2026_12_21_150000_add_inpatient_intake_details.php', '2026_12_21_160000_add_inpatient_admission_deposit.php', '2026_12_22_140000_link_service_orders_to_admissions.php'] as $file) {
        (require database_path('migrations/'.$file))->up();
    }
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00:00', 'Africa/Mogadishu'));
    $group = Group::create(['name' => 'Super Administrator', 'is_active' => true]);
    $this->user = User::create(['username' => 'ipd-test', 'password' => 'password', 'group_id' => $group->id, 'is_active' => true]);
    $this->actingAs($this->user);
    $this->seed(InpatientMenuSeeder::class);
    $patientMenu = Menu::create(['name' => 'Patients', 'is_active' => true]);
    $patientSubmenu = Submenu::create(['menu_id' => $patientMenu->id, 'name' => 'Patient Search', 'route_name' => 'patients.index', 'is_active' => true]);
    Permission::create(['group_id' => $group->id, 'submenu_id' => $patientSubmenu->id, 'can_view' => true]);
    foreach (['job_types', 'job_functions', 'branches', 'designations'] as $table) {
        DB::table($table)->insert($table === 'job_types' ? ['name' => 'Test'] : ['code' => 'IPD', 'name' => 'Test']);
    }
    $this->department = Department::create(['code' => 'IPD', 'name' => 'Admission Department', 'department_type' => 'clinical', 'has_admission' => true, 'has_consultation' => true, 'is_active' => true]);
    $employee = Employee::create(['employee_no' => 'IPD-DOC', 'first_name' => 'Test', 'last_name' => 'Doctor', 'sex' => 'female', 'phone' => '0', 'employment_status' => 'active', 'department_id' => $this->department->id, 'job_type_id' => 1, 'job_function_id' => 1, 'branch_id' => 1, 'designation_id' => 1]);
    $this->doctor = Doctor::create(['employee_id' => $employee->id, 'consultation_fee' => 0, 'is_active' => true]);
    $this->policies = app(ChargingPolicyService::class);
    $this->accommodation = app(RoomManagementService::class);
    $this->admissions = app(AdmissionService::class);
    $this->policy = $this->policies->save($this->user, ipdPolicyInput());
});

function ipdPolicyInput(array $override = []): array
{
    return array_replace(['code' => 'P-'.(RoomChargingPolicy::count() + 1), 'name' => 'Hourly policy', 'billing_cycle_hours' => 24, 'cycle_handling' => 'repeat_rules', 'status' => 'active',
        'rules' => [['from_hour' => 0, 'to_hour' => 1, 'charge_percentage' => 0], ['from_hour' => 1, 'to_hour' => 8, 'charge_percentage' => 25], ['from_hour' => 8, 'to_hour' => 12, 'charge_percentage' => 50], ['from_hour' => 12, 'to_hour' => 24, 'charge_percentage' => 100]]], $override);
}
function ipdRoom($t, array $override = []): Room
{
    return $t->accommodation->saveRoom($t->user, array_replace(['room_code' => 'R-'.(Room::count() + 1), 'room_number' => (string) (101 + Room::count()), 'room_type' => 'shared', 'maximum_beds' => 2, 'billing_basis' => 'per_bed', 'base_rate' => '10.00', 'charging_policy_id' => $t->policy->id, 'exclusive_occupancy' => false, 'status' => 'active'], $override));
}
function ipdBed($t, Room $room, array $override = []): Bed
{
    return $t->accommodation->saveBed($t->user, $room, array_replace(['bed_code' => 'B-'.(Bed::count() + 1), 'bed_number' => (string) ($room->beds()->count() + 1), 'status' => 'available'], $override));
}
function ipdReferral($t, ?Patient $patient = null): ClinicalNote
{
    $patient ??= Patient::create(['uhid' => 'IPD-'.(Patient::count() + 1), 'first_name' => 'Test', 'middle_name' => 'Existing', 'last_name' => 'Patient', 'date_of_birth' => '1990-01-01', 'gender' => 'female', 'mobile_number' => '0', 'is_active' => true]);
    $visit = Consultation::create(['consultation_no' => 'IPD-CON-'.(Consultation::count() + 1), 'patient_id' => $patient->id, 'doctor_id' => $t->doctor->id, 'consultation_date' => now()->subHours(2), 'visit_type' => 'first_visit', 'status' => 'completed', 'consultation_fee' => 0, 'discount_amount' => 0, 'registered_by' => $t->user->id]);

    return ClinicalNote::create(['consultation_id' => $visit->id, 'document' => ['refer_admission' => true, 'admission_reason' => 'Existing doctor referral reason', 'department_id' => $t->department->id, 'referral_doctor_id' => $t->doctor->id, 'priority' => 'urgent'], 'version' => 1, 'finalized_at' => now()->subHour(), 'finalized_by' => $t->user->id, 'updated_by' => $t->user->id, 'created_at' => now()->subHours(2)]);
}
function ipdPatientAdmissionUrl(ClinicalNote $note): string
{
    return route('patients.inpatient-admission.store', ['patient' => $note->consultation->patient_id, 'clinical_note_id' => $note->id]);
}
function ipdAdmitInput($t, Room $room, Bed $bed): array
{
    return ['request_key' => (string) Str::uuid(), 'room_id' => $room->id, 'bed_id' => $bed->id, 'admission_date' => now()->toDateTimeString(), 'department_id' => $t->department->id, 'attending_doctor_id' => $t->doctor->id, 'admission_type' => 'referral'];
}

function historyAmountJournal($t, string $source, string $sourceId, string $reference, array $lines): JournalEntry
{
    $total = collect($lines)->sum(fn ($line) => Consultation::asCents($line['debit']));
    $journal = JournalEntry::create(['journal_number' => 'HIST-'.(JournalEntry::count()+1), 'entry_date' => today()->toDateString(),
        'fiscal_year_id' => \App\Models\FiscalYear::first()->id, 'accounting_period_id' => \App\Models\AccountingPeriod::first()->id,
        'currency_id' => \App\Models\Currency::first()->id, 'source_type' => $source, 'source_id' => $sourceId, 'reference' => $reference, 'description' => 'Synthetic history test',
        'status' => 'posted', 'total_debit' => Consultation::asMoney($total), 'total_credit' => Consultation::asMoney($total),
        'created_by' => $t->user->id, 'updated_by' => $t->user->id, 'posted_by' => $t->user->id, 'posted_at' => now()]);
    foreach ($lines as $index => $line) $journal->lines()->create(['line_number' => $index+1] + $line);
    return $journal;
}

test('admission service amounts stay inside their admission and leave outpatient history intact', function () {
    $a = ipdDepositSetup($this);
    foreach (['2026_11_06_120000_create_opd_bills.php', '2026_11_06_130000_add_discount_to_opd_bill_lines.php'] as $file) (require database_path('migrations/'.$file))->up();
    $note=ipdReferral($this);$patient=$note->consultation->patient;$room=ipdRoom($this);$bed=ipdBed($this,$room);
    $order = fn ($name,$key,$admissionId=null) => \App\Models\ClinicalOrder::create(['consultation_id'=>$note->consultation_id,'patient_id'=>$patient->id,'doctor_id'=>$this->doctor->id,
        'kind'=>'laboratory','reference'=>$name,'selection_key'=>$key,'details'=>['text'=>$name],'status'=>'pending','submitted_by'=>$this->user->id,'inpatient_admission_id'=>$admissionId]);
    $opd=$order('OUTPATIENT-OLD','1');$opdOriginal=$opd->fresh()->getRawOriginal();
    $admission=$this->admissions->admit($this->user,$note,ipdAdmitInput($this,$room,$bed));
    $ipd=$order('ADMISSION-LAB','2',$admission->id);$pending=$order('ADMISSION-PENDING','3',$admission->id);
    foreach ([[$opd,'30.00'],[$ipd,'10.00']] as [$request,$amount]) {
        $bill=\App\Models\OpdBill::create(['request_key'=>(string)Str::uuid(),'patient_id'=>$patient->id,'doctor_id'=>$this->doctor->id,'created_by'=>$this->user->id,'service_area'=>'laboratory','bill_date'=>today()->toDateString(),'gross_amount'=>$amount,'discount_amount'=>'0.00','paid_amount'=>'0.00']);
        DB::table('opd_bill_lines')->insert(['opd_bill_id'=>$bill->id,'clinical_order_id'=>$request->id,'service_id'=>1,'service_name'=>$request->reference,'fee'=>$amount,'discount_amount'=>'0.00']);
        historyAmountJournal($this,'opd_laboratory_charge',(string)$bill->id,$bill->reference(),[['account_id'=>$a['asset']->id,'debit'=>$amount,'credit'=>'0.00'],['account_id'=>$a['liability']->id,'debit'=>'0.00','credit'=>$amount]]);
    }
    $response=$this->get(route('patients.history',$patient))->assertOk()->assertSee('Admission Services &amp; Amount Due',false)->assertDontSee('All patient visits')->assertDontSee('Service Charges &amp; Amount Due',false)->assertSee('OPD Receipts');
    $summary=$response->viewData('inpatientServiceSummaries')[$admission->id];
    expect($summary['charged'])->toBe('10.00')->and($summary['balance'])->toBe('10.00')->and($summary['pending_count'])->toBe(1)
        ->and($summary['rows']->pluck('reference')->contains('OUTPATIENT-OLD'))->toBeFalse()
        ->and($summary['rows']->pluck('reference')->contains('ADMISSION-PENDING'))->toBeTrue()
        ->and($response->viewData('orders')->flatten(1)->pluck('id')->all())->toBe([$opd->id])
        ->and($response->viewData('billsById')->count())->toBe(1)->and($opd->fresh()->getRawOriginal())->toBe($opdOriginal);
    expect(substr_count($response->getContent(),'Admission Services &amp; Amount Due'))->toBe(1);
});

test('history lists laboratory imaging consultation and unbilled requests with exact paid and due amounts', function () {
    $a = ipdDepositSetup($this);
    foreach (['2026_11_06_120000_create_opd_bills.php', '2026_11_06_130000_add_discount_to_opd_bill_lines.php'] as $file) (require database_path('migrations/'.$file))->up();
    $note = ipdReferral($this); $visit = $note->consultation; $patient = $visit->patient;
    $visit->update(['consultation_fee' => '10.00']);
    $debit = fn ($amount) => [['account_id'=>$a['asset']->id,'debit'=>$amount,'credit'=>'0.00'],['account_id'=>$a['liability']->id,'debit'=>'0.00','credit'=>$amount]];
    $credit = fn ($amount) => [['account_id'=>$a['liability']->id,'debit'=>$amount,'credit'=>'0.00'],['account_id'=>$a['asset']->id,'debit'=>'0.00','credit'=>$amount]];
    historyAmountJournal($this, 'consultation', (string)$visit->id, $visit->consultation_no, $debit('10.00'));
    historyAmountJournal($this, 'consultation_receipt', (string)$visit->id, $visit->consultation_no, $credit('3.00'));
    $billedOrder = \App\Models\ClinicalOrder::create(['consultation_id'=>$visit->id,'patient_id'=>$patient->id,'doctor_id'=>$this->doctor->id,'kind'=>'laboratory','reference'=>'LAB-BILLED','selection_key'=>'1','details'=>['text'=>'Billed blood test'],'status'=>'completed','submitted_by'=>$this->user->id]);
    foreach (['laboratory' => ['20.00','2.00','5.00','Billed blood test'], 'radiology' => ['15.00','0.00','15.00','Imaging test']] as $kind => [$gross,$discount,$paid,$name]) {
        $bill = \App\Models\OpdBill::create(['request_key'=>(string)Str::uuid(),'patient_id'=>$patient->id,'doctor_id'=>$this->doctor->id,'created_by'=>$this->user->id,'service_area'=>$kind,'bill_date'=>today()->toDateString(),'gross_amount'=>$gross,'discount_amount'=>$discount,'paid_amount'=>$paid]);
        DB::table('opd_bill_lines')->insert(['opd_bill_id'=>$bill->id,'clinical_order_id'=>$kind==='laboratory'?$billedOrder->id:null,'service_id'=>1,'service_name'=>$name,'fee'=>$gross,'discount_amount'=>$discount]);
        historyAmountJournal($this, 'opd_'.$kind.'_charge', (string)$bill->id, $bill->reference(), $debit(Consultation::asMoney(Consultation::asCents($gross)-Consultation::asCents($discount))));
        historyAmountJournal($this, 'opd_'.$kind.'_receipt', (string)$bill->id, $bill->reference(), $credit($paid));
    }
    \App\Models\ClinicalOrder::create(['consultation_id'=>$visit->id,'patient_id'=>$patient->id,'doctor_id'=>$this->doctor->id,'kind'=>'laboratory','reference'=>'LAB-PENDING','selection_key'=>'2','details'=>['text'=>'Unbilled test'],'status'=>'pending','submitted_by'=>$this->user->id]);
    $response = $this->get(route('patients.history',$patient))->assertOk()->assertDontSee('Service Charges &amp; Amount Due',false)->assertSee('Billed blood test')->assertSee('Imaging test')->assertSee('Unbilled test');
    $summarize = fn () => app(\App\Services\Reports\PatientHistoryAmounts::class)->summarize($patient,
        Consultation::where('patient_id',$patient->id)->with('doctor.employee')->get(), \App\Models\OpdBill::where('patient_id',$patient->id)->get(),
        DB::table('opd_bill_lines')->get(), collect());
    $summary = $summarize();
    expect($summary['charged'])->toBe('43.00')->and($summary['paid'])->toBe('23.00')->and($summary['balance'])->toBe('20.00')->and($summary['pending_count'])->toBe(1)
        ->and($summary['rows']->where('reference','LAB-BILLED')->count())->toBe(0)->and($summary['rows']->where('reference','LAB-PENDING')->count())->toBe(1);
    $consultReceipt = JournalEntry::where('source_type','consultation_receipt')->first();
    $reversal = historyAmountJournal($this,'reversal',(string)$consultReceipt->id,'REVERSE',$debit('3.00'));
    $reversal->update(['reversal_of_id'=>$consultReceipt->id]);
    $updated = $summarize();
    expect($updated['paid'])->toBe('20.00')->and($updated['balance'])->toBe('23.00');
});

test('patient history shows elapsed days and snapshotted bed charge without creating a bill or journal', function () {
    $patient = ipdReferral($this)->consultation->patient;
    $room = ipdRoom($this); $bed = ipdBed($this, $room);
    $admission = $this->admissions->admit($this->user, null, array_replace(ipdAdmitInput($this, $room, $bed), [
        'admission_type' => 'direct', 'admission_reason' => 'Test stay', 'priority' => 'routine',
        'admission_date' => now()->subHours(27)->subMinutes(15)->toDateTimeString(),
    ]), $patient->id);
    $room->update(['base_rate' => '99.00']);
    $summary = app(\App\Services\Inpatient\AdmissionStaySummary::class)->summarize($admission);
    expect($summary['duration']['days'])->toBe('1.135')->and($summary['duration']['label'])->toBe('1 day 3 hours 15 minutes')
        ->and($summary['amount'])->toBe('12.50')->and($summary['assignments'][0]['assignment']->room_base_rate)->toBe('10.00');
    $this->get(route('patients.history', $patient))->assertOk()->assertSee('Length of stay')->assertSee('Bed Charge (USD, estimate)')
        ->assertDontSee('1.135')->assertSee('1 day 3 hours 15 minutes')->assertSee('12.50')->assertSee('Hourly policy');
    expect(JournalEntry::count())->toBe(0)->and(InpatientAdmission::count())->toBe(1)->and(InpatientBedAssignment::count())->toBe(1);
});

test('history sums individual transfer charges and freezes completed stays at their recorded end', function () {
    $note = ipdReferral($this); $room = ipdRoom($this); $bed = ipdBed($this, $room);
    $admission = $this->admissions->admit($this->user, $note, ipdAdmitInput($this, $room, $bed));
    $this->travel(10)->hours();
    $otherRoom = ipdRoom($this, ['base_rate' => '40.00', 'billing_basis' => 'per_room', 'maximum_beds' => 3]);
    $otherBed = ipdBed($this, $otherRoom);
    $this->admissions->transfer($this->user, $admission, ['request_key' => (string) Str::uuid(), 'room_id' => $otherRoom->id,
        'bed_id' => $otherBed->id, 'assigned_at' => now()->toDateTimeString(), 'transfer_reason' => 'Test transfer']);
    $this->travel(3)->hours();
    $assignment = $admission->fresh()->currentBedAssignment;
    $assignment->update(['released_at' => now(), 'released_by' => $this->user->id, 'active_admission_id' => null, 'active_bed_id' => null, 'exclusive_room_id' => null]);
    $admission->update(['status' => 'discharged', 'active_patient_id' => null, 'discharged_at' => now(), 'discharged_by' => $this->user->id]);
    $otherBed->update(['status' => 'available']);
    $this->travel(7)->days();
    $summary = app(\App\Services\Inpatient\AdmissionStaySummary::class)->summarize($admission->fresh());
    expect($summary['duration']['days'])->toBe('0.542')->and($summary['duration']['label'])->toBe('13 hours')
        ->and($summary['assignments'][0]['amount'])->toBe('5.00')->and($summary['assignments'][1]['amount'])->toBe('10.00')
        ->and($summary['amount'])->toBe('15.00')->and($summary['until']->eq($admission->discharged_at))->toBeTrue();
    $this->get(route('patients.history', $note->consultation->patient))->assertOk()->assertSee('15.00')->assertSee('13 hours');
    expect(JournalEntry::count())->toBe(0);
});

test('history never presents an unconfigured bed charge as zero and clamps an unreleased closed stay', function () {
    $note = ipdReferral($this); $room = ipdRoom($this, ['charging_policy_id' => null]); $bed = ipdBed($this, $room);
    $admission = $this->admissions->admit($this->user, $note, ipdAdmitInput($this, $room, $bed));
    $this->travel(1)->days();
    $admission->update(['status' => 'discharged', 'active_patient_id' => null, 'discharged_at' => now(), 'discharged_by' => $this->user->id]);
    $this->travel(4)->days();
    $summary = app(\App\Services\Inpatient\AdmissionStaySummary::class)->summarize($admission->fresh());
    expect($summary['duration']['days'])->toBe('1.000')->and($summary['amount'])->toBeNull()
        ->and($summary['assignments'][0]['duration']['days'])->toBe('1.000')->and($admission->fresh()->currentBedAssignment->released_at)->toBeNull();
    $this->get(route('patients.history', $note->consultation->patient))->assertOk()->assertSee('Not configured / needs review')->assertSee('1 day');
    expect(JournalEntry::count())->toBe(0);
    $admission->update(['discharged_at' => null]);
    $unknownEnd = app(\App\Services\Inpatient\AdmissionStaySummary::class)->summarize($admission->fresh());
    expect($unknownEnd['duration'])->toBeNull()->and($unknownEnd['amount'])->toBeNull();
});

test('active inpatient admission disables outpatient entry and exposes directory status without deactivating patient', function () {
    $note = ipdReferral($this); $patient = $note->consultation->patient;
    $room = ipdRoom($this); $bed = ipdBed($this, $room);
    $admission = $this->admissions->admit($this->user, $note, ipdAdmitInput($this, $room, $bed));
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'patients.index'))->update(['can_create' => true, 'can_edit' => true]);
    Menu::firstOrCreate(['name' => 'Management'], ['is_active' => true]);
    $this->seed(\Database\Seeders\ConsultationPolicyMenuSeeder::class);
    foreach (['2026_11_06_120000_create_opd_bills.php', '2026_11_06_130000_add_discount_to_opd_bill_lines.php'] as $file) (require database_path('migrations/'.$file))->up();
    $this->getJson(route('patients.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertJsonPath('data.0.is_active', true)->assertJsonPath('data.0.is_admitted', true)
        ->assertJsonPath('data.0.active_admission_number', $admission->admission_number);
    $this->get(route('consultations.create', ['patient_id' => $patient->id]))->assertStatus(409)->assertSee($admission->admission_number)->assertSee('Patient History');
    $this->get(route('patients.opd-services', $patient))->assertStatus(409)->assertSee($admission->admission_number);
    $this->getJson(route('patients.opd-services', $patient))->assertUnprocessable()->assertJsonValidationErrors('patient_id');
    $payload = ['patient_id' => $patient->id, 'doctor_id' => $this->doctor->id, 'consultation_date' => now()->format('Y-m-d\TH:i'), 'visit_type' => 'first_visit', 'discount_amount' => '0.00', 'payment_mode' => 'due', 'paid_amount' => '0.00'];
    $this->postJson(route('consultations.quote'), $payload)->assertUnprocessable()->assertJsonValidationErrors('patient_id');
    $this->postJson(route('consultations.store'), $payload)->assertUnprocessable()->assertJsonValidationErrors('patient_id');
    $this->postJson(route('patients.opd-services.store', $patient), [])->assertUnprocessable()->assertJsonValidationErrors('patient_id');
    $originalPatient = $patient->getRawOriginal();
    $this->putJson(route('patients.update', $patient), ['first_name' => 'Blocked change', 'is_active' => false])->assertUnprocessable()
        ->assertJsonValidationErrors('patient_id')->assertSee($admission->admission_number);
    expect($patient->fresh()->getRawOriginal())->toBe($originalPatient);
    try {
        app(\App\Services\Accounting\OpdBillingService::class)->save($patient, ['request_key' => (string) Str::uuid()], $this->user);
        $this->fail('A direct billing service call bypassed the inpatient guard.');
    } catch (\Illuminate\Validation\ValidationException $error) {
        expect($error->errors())->toHaveKey('patient_id');
    }
    $this->get(route('patients.history', $patient))->assertOk()->assertSee($admission->admission_number);
    $this->getJson(route('inpatient.current.show', $admission))->assertOk();
    expect($patient->fresh()->is_active)->toBeTrue()->and(Consultation::count())->toBe(1)
        ->and(\App\Models\OpdBill::count())->toBe(0)->and(JournalEntry::count())->toBe(0)->and(InpatientAdmission::count())->toBe(1);
});

test('outpatient actions become available again when an admission ends without altering patient master status', function () {
    $note = ipdReferral($this); $patient = $note->consultation->patient;
    $room = ipdRoom($this); $bed = ipdBed($this, $room);
    $admission = $this->admissions->admit($this->user, $note, ipdAdmitInput($this, $room, $bed));
    // Model a completed stay in this isolated fixture; this is not a production discharge action.
    $admission->currentBedAssignment->update(['released_at' => now(), 'released_by' => $this->user->id, 'active_admission_id' => null, 'active_bed_id' => null, 'exclusive_room_id' => null]);
    $bed->update(['status' => 'available']);
    $admission->update(['status' => 'discharged', 'active_patient_id' => null, 'discharged_at' => now(), 'discharged_by' => $this->user->id]);
    $this->getJson(route('patients.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()
        ->assertJsonPath('data.0.is_admitted', false)->assertJsonPath('data.0.active_admission_number', null)->assertJsonPath('data.0.is_active', true);
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'patients.index'))->update(['can_create' => true, 'can_edit' => true]);
    $this->get(route('consultations.create', ['patient_id' => $patient->id]))->assertOk();
    $this->get(route('patients.opd-services', $patient))->assertOk();
    expect(app(\App\Services\ConsultationEligibilityService::class)->patient($patient->id)->id)->toBe($patient->id);
    $this->putJson(route('patients.update', $patient), ['first_name' => 'Updated after stay'])->assertOk();
    expect($patient->fresh()->first_name)->toBe('Updated after stay');
});

function ipdDepositSetup($t): array
{
    $menu = Menu::create(['name' => 'Accounting', 'is_active' => true]);
    $sub = Submenu::create(['menu_id' => $menu->id, 'name' => 'Journals', 'route_name' => 'accounting.journals.index', 'is_active' => true]);
    Permission::create(['group_id' => $t->user->group_id, 'submenu_id' => $sub->id, 'can_view' => true, 'can_post' => true]);
    $accounts = [];
    foreach (['asset' => 'debit', 'liability' => 'credit'] as $category => $balance) {
        $type = \App\Models\AccountType::create(['code' => strtoupper(substr($category, 0, 3)), 'name' => $category, 'category' => $category, 'normal_balance' => $balance, 'is_active' => true]);
        $accounts[$category] = \App\Models\Account::create(['account_code' => $category === 'asset' ? '110104' : '210105', 'account_name' => $category === 'asset' ? 'Configured Merchant' : 'Patient Advances and Deposits', 'account_type_id' => $type->id, 'normal_balance' => $balance, 'is_active' => true, 'is_postable' => true, 'is_contra' => false]);
    }
    \App\Models\AccountingSetting::create(['setting_group' => 'receipts', 'setting_key' => 'receipt_account', 'service_area' => 'general', 'account_id' => $accounts['asset']->id, 'is_active' => true, 'is_default' => true]);
    $t->seed(\Database\Seeders\InpatientDepositAccountingSeeder::class);
    \App\Models\Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'is_active' => true, 'decimal_places' => 2]);
    $year = \App\Models\FiscalYear::create(['code' => '2026', 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open', 'is_current' => true]);
    $accounts['period'] = \App\Models\AccountingPeriod::create(['fiscal_year_id' => $year->id, 'period_number' => 12, 'code' => 'IPD-DEC', 'name' => 'December', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'open']);
    return $accounts;
}

test('admission deposit posts once to configured receipt and patient liability and prints the posted receipt', function () {
    $accounts = ipdDepositSetup($this); $note = ipdReferral($this); $room = ipdRoom($this); $bed = ipdBed($this, $room);
    $input = ipdAdmitInput($this, $room, $bed) + ['deposit_amount' => '25.65', 'receipt_account_id' => $accounts['asset']->id, 'deposit_reference' => 'TEST-RECEIPT'];
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertOk();
    $admission = InpatientAdmission::sole(); $journal = JournalEntry::sole();
    expect($admission->deposit_amount)->toBe('25.65')->and($admission->deposit_journal_id)->toBe($journal->id)
        ->and($journal->status)->toBe('posted')->and($journal->total_debit)->toBe('25.65')->and($journal->total_credit)->toBe('25.65')
        ->and($journal->source_type)->toBe('inpatient_admission_deposit')->and($journal->entry_date->toDateString())->toBe('2026-12-08')
        ->and($journal->lines()->where('account_id', $accounts['asset']->id)->value('debit'))->toBe('25.65')
        ->and($journal->lines()->where('account_id', $accounts['liability']->id)->value('credit'))->toBe('25.65');
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertOk();
    expect(JournalEntry::count())->toBe(1)->and(InpatientAdmission::count())->toBe(1);
    $url = route('patients.inpatient-admission.deposit-receipt', ['patient' => $admission->patient_id, 'admission' => $admission]);
    $this->get($url)->assertOk()->assertSee('Admission Deposit Receipt')->assertSee('25.65')->assertSee('TEST-RECEIPT')->assertSee('logo')->assertSee('12:00:00');
    $other = ipdReferral($this)->consultation->patient;
    $this->get(route('patients.inpatient-admission.deposit-receipt', ['patient' => $other, 'admission' => $admission]))->assertNotFound();
});

test('invalid deposits mappings closed periods or missing posting permission roll back the complete admission', function () {
    $a = ipdDepositSetup($this); $note = ipdReferral($this); $room = ipdRoom($this); $bed = ipdBed($this, $room);
    $input = ipdAdmitInput($this, $room, $bed) + ['deposit_amount' => '10.00', 'receipt_account_id' => $a['asset']->id];
    foreach (['-1', '1.001', '1e3', '10000000000', 'not money'] as $amount) {
        $this->postJson(ipdPatientAdmissionUrl($note), array_replace($input, ['deposit_amount' => $amount]))->assertUnprocessable();
    }
    $this->postJson(ipdPatientAdmissionUrl($note), array_replace($input, ['receipt_account_id' => $a['liability']->id]))->assertUnprocessable();
    $a['period']->update(['status' => 'closed']);
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertUnprocessable();
    $a['period']->update(['status' => 'open']);
    \App\Models\AccountingSetting::where('setting_group', 'inpatient')->update(['is_active' => false]);
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertUnprocessable();
    \App\Models\AccountingSetting::where('setting_group', 'inpatient')->update(['is_active' => true]);
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'accounting.journals.index'))->update(['can_post' => false]);
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertForbidden();
    expect(InpatientAdmission::count())->toBe(0)->and(InpatientBedAssignment::count())->toBe(0)->and(JournalEntry::count())->toBe(0)->and($bed->fresh()->status)->toBe('available');
    $this->postJson(ipdPatientAdmissionUrl($note), array_replace($input, ['deposit_amount' => '0.00']))->assertOk();
    expect(InpatientAdmission::sole()->deposit_journal_id)->toBeNull()->and(JournalEntry::count())->toBe(0);
});

test('admission audit failure rolls back even an already constructed deposit journal', function () {
    $a = ipdDepositSetup($this); $note = ipdReferral($this); $room = ipdRoom($this); $bed = ipdBed($this, $room);
    AccountingAuditLog::creating(function ($audit) { if ($audit->module === 'inpatient' && $audit->action === 'admitted') throw new DomainException('Audit unavailable'); });
    try {
        $this->postJson(ipdPatientAdmissionUrl($note), ipdAdmitInput($this, $room, $bed) + ['deposit_amount' => '50.00', 'receipt_account_id' => $a['asset']->id])->assertUnprocessable();
    } finally { AccountingAuditLog::flushEventListeners(); }
    expect(InpatientAdmission::count())->toBe(0)->and(InpatientBedAssignment::count())->toBe(0)->and(JournalEntry::count())->toBe(0)
        ->and(DB::table('journal_entry_lines')->count())->toBe(0)->and($bed->fresh()->status)->toBe('available');
});

test('billing room override uses approved rate snapshot without allocating that room and rejects unapproved changes', function () {
    $note = ipdReferral($this); $room = ipdRoom($this); $bed = ipdBed($this, $room); $billing = ipdRoom($this, ['base_rate' => '40.00']);
    $input = ipdAdmitInput($this, $room, $bed) + ['billing_room_id' => $billing->id, 'billing_override_reason' => 'Approved accommodation concession'];
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertForbidden();
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'inpatient.current.index'))->update(['can_approve' => true]);
    $this->postJson(ipdPatientAdmissionUrl($note), array_replace($input, ['billing_override_reason' => '']))->assertUnprocessable();
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertOk();
    $assignment = InpatientBedAssignment::sole();
    expect($assignment->room_id)->toBe($room->id)->and($assignment->room_base_rate)->toBe('40.00')
        ->and($assignment->accommodation_snapshot['billing_room_code'])->toBe($billing->room_code)
        ->and($billing->assignments()->count())->toBe(0)
        ->and(InpatientAdmission::sole()->intake_details['authorized_by']['id'])->toBe($this->user->id);
    $estimate = app(RoomChargeCalculator::class)->calculate($assignment, CarbonImmutable::now()->addHours(4));
    expect($estimate['amount'])->toBe('10.00');
});

test('company coverage validates exact contributions stores names and never fabricates a company receivable', function () {
    $note = ipdReferral($this); $room = ipdRoom($this); $bed = ipdBed($this, $room);
    $details = ['emergency_enabled' => '0', 'mlc_enabled' => '0', 'billing_category' => 'company', 'company_enabled' => '1', 'company_name' => 'Test Employer',
        'company_employee_name' => 'Test member', 'company_employee_code' => 'EMP-1', 'patient_percentage' => '20.25', 'company_percentage' => '79.75', 'referred_by' => 'Forged referrer', 'order_of' => 'ORDER-1'];
    foreach ([['company_percentage' => '79.74'], ['company_name' => ''], ['billing_category' => 'self_pay'], ['company_employee_code' => '']] as $changes) {
        $this->postJson(ipdPatientAdmissionUrl($note), ipdAdmitInput($this, $room, $bed) + ['details' => array_replace($details, $changes)])->assertUnprocessable();
    }
    $this->postJson(ipdPatientAdmissionUrl($note), ipdAdmitInput($this, $room, $bed) + ['details' => $details])->assertOk();
    $admission = InpatientAdmission::sole();
    expect($admission->intake_details['company']['patient_percentage'])->toBe('20.25')
        ->and($admission->intake_details['company']['company_percentage'])->toBe('79.75')
        ->and($admission->intake_details['referred_by'])->toBe($this->doctor->employee->full_name)->and(JournalEntry::count())->toBe(0);
    $this->get(route('inpatient.current.show', ['admission' => $admission, 'print' => 1]))->assertOk()->assertSee('Test Employer')->assertSee('20.25% / 79.75%')->assertSee('ORDER-1');
});

test('reference style intake persists validated master snapshots and renders them without posting money', function () {
    $note = ipdReferral($this);
    $room = ipdRoom($this); $bed = ipdBed($this, $room);
    $diagnosis = ClinicalTerm::create(['kind' => 'diagnosis', 'name' => 'Test diagnosis', 'name_key' => 'test diagnosis', 'code' => 'T-1', 'is_active' => true, 'created_by' => $this->user->id]);
    $staff = Employee::first();
    $input = ipdAdmitInput($this, $room, $bed) + ['details' => [
        'classification' => 'medical', 'rmo_doctor_id' => $this->doctor->id,
        'supervisor_employee_id' => $staff->id, 'nurse_employee_id' => $staff->id,
        'diagnosis_ids' => [$diagnosis->id], 'emergency_enabled' => '1', 'emergency_name' => 'Test contact',
        'emergency_phone' => '0610000000', 'emergency_address' => 'Test address', 'consent_taken' => '0',
        'mlc_enabled' => '1', 'mlc_number' => 'TEST-MLC', 'mlc_type' => 'Test type',
    ]];
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertOk();
    $admission = InpatientAdmission::sole();
    expect($admission->intake_details)->toMatchArray(['classification' => 'medical', 'consent_taken' => false])
        ->and($admission->intake_details['diagnoses'][0]['name'])->toBe('Test diagnosis')
        ->and($admission->intake_details['rmo']['id'])->toBe($this->doctor->id)
        ->and($admission->intake_details['emergency_contact']['name'])->toBe('Test contact')
        ->and($admission->intake_details['mlc']['number'])->toBe('TEST-MLC')
        ->and(JournalEntry::count())->toBe(0)->and(ClinicalNote::count())->toBe(1);
    $diagnosis->update(['name' => 'Changed master name']);
    $this->get(route('inpatient.current.show', ['admission' => $admission, 'print' => 1]))->assertOk()->assertSee('Test diagnosis')->assertSee('TEST-MLC')->assertSee('Test contact');
    $this->get(route('patients.history', $note->consultation->patient))->assertOk()->assertSee('Test diagnosis')->assertSee('TEST-MLC')->assertDontSee('patient-admission.js');
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertOk();
    expect(InpatientAdmission::count())->toBe(1)->and(InpatientBedAssignment::count())->toBe(1);
});

test('intake rejects inactive diagnosis and staff or incomplete conditional fields atomically', function () {
    $note = ipdReferral($this); $room = ipdRoom($this); $bed = ipdBed($this, $room);
    $diagnosis = ClinicalTerm::create(['kind' => 'diagnosis', 'name' => 'Inactive diagnosis', 'name_key' => 'inactive diagnosis', 'is_active' => false, 'created_by' => $this->user->id]);
    $base = ['emergency_enabled' => '0', 'mlc_enabled' => '0'];
    foreach ([
        ['diagnosis_ids' => [$diagnosis->id]], ['supervisor_employee_id' => 999999],
        ['emergency_enabled' => '1'], ['mlc_enabled' => '1'], ['classification' => 'unknown'],
        ['third_doctor_id' => $this->doctor->id], ['diagnosis_ids' => [$diagnosis->id, $diagnosis->id]],
        ['classification' => 'medical', 'unexpected' => 'forged'],
    ] as $details) {
        $this->postJson(ipdPatientAdmissionUrl($note), ipdAdmitInput($this, $room, $bed) + ['details' => array_replace($base, $details)])->assertUnprocessable();
        expect(InpatientAdmission::count())->toBe(0)->and(InpatientBedAssignment::count())->toBe(0)->and($bed->fresh()->status)->toBe('available');
    }
    $this->postJson(ipdPatientAdmissionUrl($note), ipdAdmitInput($this, $room, $bed) + ['details' => $base + ['emergency_name' => 'Stale hidden value', 'mlc_number' => 'Stale number']])->assertOk();
    expect(InpatientAdmission::sole()->intake_details['emergency_contact'])->toBeNull()->and(InpatientAdmission::sole()->intake_details['mlc'])->toBeNull();
});

test('dedicated admission page enforces permission active patient and duplicate admission guards', function () {
    $note = ipdReferral($this); $patient = $note->consultation->patient;
    $url = route('patients.inpatient-admission.create', $patient);
    $this->get($url)->assertOk();
    $sub = Submenu::where('route_name', 'inpatient.current.index')->sole();
    Permission::where('submenu_id', $sub->id)->update(['can_create' => false]);
    $this->get($url)->assertForbidden();
    Permission::where('submenu_id', $sub->id)->update(['can_create' => true]);
    $patient->update(['is_active' => false]);
    $this->get($url)->assertUnprocessable();
    $patient->update(['is_active' => true]);
    $room = ipdRoom($this); $bed = ipdBed($this, $room);
    $admission = $this->admissions->admit($this->user, $note, ipdAdmitInput($this, $room, $bed));
    $this->get($url)->assertUnprocessable()->assertSee($admission->admission_number);
});

test('room capacity includes configured physical beds and cannot be reduced below them', function () {
    $room = ipdRoom($this, ['maximum_beds' => 3]);
    foreach (range(1, 3) as $i) {
        ipdBed($this, $room);
    }
    $this->postJson(route('inpatient.beds.store', $room), ['bed_code' => 'EXTRA', 'bed_number' => '4', 'status' => 'available'])->assertUnprocessable()->assertJsonFragment(['message' => 'This room has reached its maximum bed capacity of 3.']);
    $this->putJson(route('inpatient.rooms.update', $room), [...$room->toArray(), 'maximum_beds' => 2])->assertUnprocessable();
    expect($room->beds()->count())->toBe(3)->and($room->fresh()->maximum_beds)->toBe(3);
    $this->get(route('inpatient.rooms.index'))->assertOk()->assertSee('Remaining Slots')->assertDontSee('jquery.dataTables')->assertDontSee('https://cdn.jsdelivr.net')->assertDontSee('https://unpkg.com');
});

test('inactive beds still occupy physical slots and room and bed history cannot be deleted', function () {
    $room = ipdRoom($this, ['maximum_beds' => 1]);
    $bed = ipdBed($this, $room, ['status' => 'inactive']);
    $this->postJson(route('inpatient.beds.store', $room), ['bed_code' => 'EXTRA', 'bed_number' => '2', 'status' => 'available'])->assertUnprocessable();
    expect(fn () => $bed->delete())->toThrow(DomainException::class);
    expect(fn () => $room->delete())->toThrow(DomainException::class);
});

test('hourly policies reject gaps overlaps invalid percentages and incomplete cycles', function (array $rules) {
    $this->postJson(route('inpatient.policies.store'), ipdPolicyInput(['rules' => $rules]))->assertUnprocessable();
    expect(RoomChargingPolicy::count())->toBe(1);
})->with([
    'gap' => [[['from_hour' => 0, 'to_hour' => 8, 'charge_percentage' => 25], ['from_hour' => 10, 'to_hour' => 24, 'charge_percentage' => 100]]],
    'overlap' => [[['from_hour' => 0, 'to_hour' => 8, 'charge_percentage' => 25], ['from_hour' => 7, 'to_hour' => 24, 'charge_percentage' => 100]]],
    'incomplete' => [[['from_hour' => 0, 'to_hour' => 12, 'charge_percentage' => 100]]],
    'negative' => [[['from_hour' => -1, 'to_hour' => 24, 'charge_percentage' => 100]]],
    'too much' => [[['from_hour' => 0, 'to_hour' => 24, 'charge_percentage' => 101]]],
    'reversed' => [[['from_hour' => 1, 'to_hour' => 0, 'charge_percentage' => 10]]],
    'beyond' => [[['from_hour' => 0, 'to_hour' => 25, 'charge_percentage' => 100]]],
]);

test('patient intake reuses finalized referrals without duplicate source rows and excludes drafts', function () {
    $note = ipdReferral($this);
    $draft = ipdReferral($this);
    $draft->update(['finalized_at' => null]);
    expect(app(InpatientDirectory::class)->referrals()->count())->toBe(1);
    expect(ClinicalNote::count())->toBe(2)->and(Patient::count())->toBe(2)->and(InpatientAdmission::count())->toBe(0);
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $this->postJson(ipdPatientAdmissionUrl($draft), ipdAdmitInput($this, $room, $bed))->assertUnprocessable();
});

test('admission reuses identities atomically retains referral data and is idempotent', function () {
    $note = ipdReferral($this);
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $original = $note->getRawOriginal('document');
    $input = ipdAdmitInput($this, $room, $bed);
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertOk();
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertOk();
    $admission = InpatientAdmission::sole();
    expect($admission->admission_number)->toBe('ADM-2026-00001')->and($admission->patient_id)->toBe($note->consultation->patient_id)
        ->and($admission->referring_doctor_id)->toBe($this->doctor->id)->and($admission->department_id)->toBe($this->department->id)
        ->and($bed->fresh()->status)->toBe('occupied')->and(InpatientBedAssignment::count())->toBe(1)
        ->and($note->fresh()->getRawOriginal('document'))->toBe($original)->and(JournalEntry::count())->toBe(0);
    $this->get(route('inpatient.current.index'))->assertOk()->assertSee($admission->admission_number);
    $this->getJson(route('inpatient.current.show', $admission))->assertOk()->assertSee('Bed Assignment History');
    $this->get(route('inpatient.current.show', [$admission, 'print' => 1]))->assertOk()->assertSee('Inpatient Admission Record')->assertSee('Dr. Sumait Hospital');
});

test('duplicate patient admissions and double bed allocations are rejected without partial writes', function () {
    $note = ipdReferral($this);
    $room = ipdRoom($this);
    $one = ipdBed($this, $room);
    $two = ipdBed($this, $room);
    $this->admissions->admit($this->user, $note, ipdAdmitInput($this, $room, $one));
    $samePatient = ipdReferral($this, $note->consultation->patient);
    $otherPatient = ipdReferral($this);
    $this->postJson(ipdPatientAdmissionUrl($samePatient), ipdAdmitInput($this, $room, $two))->assertUnprocessable();
    $this->postJson(ipdPatientAdmissionUrl($otherPatient), ipdAdmitInput($this, $room, $one))->assertUnprocessable();
    expect(InpatientAdmission::count())->toBe(1)->and(InpatientBedAssignment::count())->toBe(1)->and($two->fresh()->status)->toBe('available');
});

test('exclusive VIP keeps physical second bed free but unavailable to another admission', function () {
    $room = ipdRoom($this, ['room_type' => 'vip', 'billing_basis' => 'per_room', 'base_rate' => '50.00', 'exclusive_occupancy' => true]);
    $one = ipdBed($this, $room);
    $two = ipdBed($this, $room);
    $admission = $this->admissions->admit($this->user, ipdReferral($this), ipdAdmitInput($this, $room, $one));
    expect($two->fresh()->status)->toBe('available')->and(app(InpatientDirectory::class)->availableRooms())->toHaveCount(0)
        ->and(app(InpatientDirectory::class)->metrics()['Available Beds'])->toBe(0)
        ->and(app(InpatientDirectory::class)->metrics()['Occupancy'])->toBe('50%');
    $this->postJson(ipdPatientAdmissionUrl(ipdReferral($this)), ipdAdmitInput($this, $room, $two))->assertUnprocessable();
    $charge = app(RoomChargeCalculator::class)->calculate($admission->currentBedAssignment, now()->toImmutable()->addHours(24));
    expect($charge['amount'])->toBe('50.00')->and(JournalEntry::count())->toBe(0);
});

test('ordinary CRUD cannot set occupied or release an occupied bed or disable an occupied room', function () {
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $this->postJson(route('inpatient.beds.store', $room), ['bed_code' => 'FORGED', 'bed_number' => 'F', 'status' => 'occupied'])->assertUnprocessable();
    $this->admissions->admit($this->user, ipdReferral($this), ipdAdmitInput($this, $room, $bed));
    $this->putJson(route('inpatient.beds.update', [$room, $bed]), [...$bed->toArray(), 'status' => 'available'])->assertUnprocessable();
    $this->putJson(route('inpatient.rooms.update', $room), [...$room->toArray(), 'status' => 'blocked'])->assertUnprocessable();
    expect($bed->fresh()->status)->toBe('occupied')->and($room->fresh()->status)->toBe('active');
});

test('transfers preserve admission number close old assignment snapshot new terms and are idempotent', function () {
    $oldRoom = ipdRoom($this);
    $oldBed = ipdBed($this, $oldRoom);
    $newRoom = ipdRoom($this, ['base_rate' => '50.00', 'billing_basis' => 'per_room', 'exclusive_occupancy' => true, 'room_type' => 'vip']);
    $newBed = ipdBed($this, $newRoom);
    $admission = $this->admissions->admit($this->user, ipdReferral($this), ipdAdmitInput($this, $oldRoom, $oldBed));
    $original = $admission->currentBedAssignment;
    $this->accommodation->saveRoom($this->user, [...$oldRoom->toArray(), 'base_rate' => '15.00'], $oldRoom);
    $input = ['request_key' => (string) Str::uuid(), 'room_id' => $newRoom->id, 'bed_id' => $newBed->id, 'assigned_at' => now()->toDateTimeString(), 'transfer_reason' => 'Patient accommodation transfer'];
    $this->postJson(route('inpatient.current.transfer', $admission), $input)->assertOk();
    $this->postJson(route('inpatient.current.transfer', $admission), $input)->assertOk();
    expect(InpatientAdmission::count())->toBe(1)->and(InpatientBedAssignment::count())->toBe(2)
        ->and($admission->fresh()->admission_number)->toBe($admission->admission_number)
        ->and($oldBed->fresh()->status)->toBe('available')->and($newBed->fresh()->status)->toBe('occupied')
        ->and($original->fresh()->room_base_rate)->toBe('10.00')->and($original->fresh()->released_at)->not->toBeNull()
        ->and($admission->fresh()->currentBedAssignment->room_base_rate)->toBe('50.00')->and(JournalEntry::count())->toBe(0);
    expect(fn () => $original->fresh()->update(['room_base_rate' => 999]))->toThrow(DomainException::class);
});

test('charging calculator respects configured hour boundaries and repeated cycles using snapshots', function (int $seconds, string $amount) {
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $a = $this->admissions->admit($this->user, ipdReferral($this), ipdAdmitInput($this, $room, $bed))->currentBedAssignment;
    $this->policies->save($this->user, ipdPolicyInput(['code' => $this->policy->code, 'rules' => [['from_hour' => 0, 'to_hour' => 24, 'charge_percentage' => 100]]]), $this->policy);
    $this->accommodation->saveRoom($this->user, [...$room->toArray(), 'base_rate' => '99.00'], $room);
    expect(app(RoomChargeCalculator::class)->calculate($a->fresh(), $a->assigned_at->addSeconds($seconds))['amount'])->toBe($amount);
})->with([[0, '0.00'], [3599, '0.00'], [3600, '2.50'], [8 * 3600, '5.00'], [12 * 3600, '10.00'], [24 * 3600, '10.00'], [30 * 3600, '12.50'], [48 * 3600, '20.00']]);

test('permissions protect mutations and room-only users cannot see occupied patient identities', function () {
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $note = ipdReferral($this);
    $this->admissions->admit($this->user, $note, ipdAdmitInput($this, $room, $bed));
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', '!=', 'inpatient.rooms.index'))->update(['can_view' => false]);
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'inpatient.rooms.index'))->update(['can_create' => false]);
    $this->getJson(route('inpatient.rooms.show', $room))->assertOk()->assertDontSee($note->consultation->patient->uhid);
    $this->get(route('inpatient.current.index'))->assertForbidden();
    $this->postJson(route('inpatient.rooms.store'), [])->assertForbidden();
    $this->getJson(route('inpatient.availability'))->assertForbidden();
    $this->seed(InpatientMenuSeeder::class);
    expect(Menu::where('name', 'Inpatient')->count())->toBe(1)->and(Submenu::where('route_name', 'like', 'inpatient.%')->count())->toBe(5); // includes IPD Billing
    $this->get(route('inpatient.current.index'))->assertForbidden();
});

test('admission audit failure rolls back admission assignment bed and source remains intact', function () {
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $note = ipdReferral($this);
    AccountingAuditLog::creating(function ($record) {
        if ($record->action === 'admitted') {
            throw new RuntimeException('Synthetic audit failure');
        }
    });
    try {
        $this->admissions->admit($this->user, $note, ipdAdmitInput($this, $room, $bed));
        $this->fail('Audit failure must roll back');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('Synthetic audit failure');
    } finally {
        AccountingAuditLog::flushEventListeners();
    }
    expect(InpatientAdmission::count())->toBe(0)->and(InpatientBedAssignment::count())->toBe(0)->and($bed->fresh()->status)->toBe('available')
        ->and($note->fresh()->document['refer_admission'])->toBeTrue()->and(JournalEntry::count())->toBe(0);
});

test('unavailable accommodation and ineffective charging policy reject admission atomically', function (string $condition) {
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $note = ipdReferral($this);
    if (in_array($condition, ['maintenance', 'blocked', 'inactive'], true)) {
        $bed->update(['status' => $condition]);
    } elseif ($condition === 'room') {
        $room->update(['status' => 'blocked']);
    } elseif ($condition === 'policy') {
        $this->policy->update(['status' => 'inactive']);
    } elseif ($condition === 'future policy') {
        $this->policy->update(['effective_from' => now()->addDay()->toDateString()]);
    } elseif ($condition === 'department') {
        $this->department->update(['has_admission' => false]);
    } else {
        $this->doctor->update(['is_active' => false]);
    }
    $this->postJson(ipdPatientAdmissionUrl($note), ipdAdmitInput($this, $room, $bed))->assertUnprocessable();
    expect(InpatientAdmission::count())->toBe(0)->and(InpatientBedAssignment::count())->toBe(0)->and(JournalEntry::count())->toBe(0);
})->with(['maintenance', 'blocked', 'inactive', 'room', 'policy', 'future policy', 'department', 'doctor']);

test('exclusive same room transfer is permitted and an invalid transfer leaves the old assignment intact', function () {
    $room = ipdRoom($this, ['room_type' => 'vip', 'exclusive_occupancy' => true, 'billing_basis' => 'per_room']);
    $one = ipdBed($this, $room);
    $two = ipdBed($this, $room);
    $admission = $this->admissions->admit($this->user, ipdReferral($this), ipdAdmitInput($this, $room, $one));
    $input = ['request_key' => (string) Str::uuid(), 'room_id' => $room->id, 'bed_id' => $two->id, 'assigned_at' => now()->subHour()->toDateTimeString(), 'transfer_reason' => 'Move within the VIP room'];
    $this->postJson(route('inpatient.current.transfer', $admission), $input)->assertUnprocessable();
    expect($one->fresh()->status)->toBe('occupied')->and($two->fresh()->status)->toBe('available')->and(InpatientBedAssignment::count())->toBe(1);
    $input['assigned_at'] = now()->toDateTimeString();
    $this->postJson(route('inpatient.current.transfer', $admission), $input)->assertOk();
    expect($one->fresh()->status)->toBe('available')->and($two->fresh()->status)->toBe('occupied')
        ->and(InpatientBedAssignment::whereNotNull('exclusive_room_id')->count())->toBe(1);
});

test('arbitrary fractional hour rules are configurable and preserve exact policy dates', function () {
    $policy = $this->policies->save($this->user, ipdPolicyInput(['effective_to' => '2026-12-31', 'rules' => [
        ['from_hour' => '0', 'to_hour' => '.5', 'charge_percentage' => '0'],
        ['from_hour' => '.5', 'to_hour' => '1.25', 'charge_percentage' => '15'],
        ['from_hour' => '1.25', 'to_hour' => '4', 'charge_percentage' => '20'],
        ['from_hour' => '4', 'to_hour' => '8', 'charge_percentage' => '40'],
        ['from_hour' => '8', 'to_hour' => '18', 'charge_percentage' => '80'],
        ['from_hour' => '18', 'to_hour' => '24', 'charge_percentage' => '100'],
    ]]));
    $this->getJson(route('inpatient.policies.show', $policy))->assertOk()->assertJsonPath('effective_to', '2026-12-31')->assertJsonCount(6, 'rules');
    $room = ipdRoom($this, ['charging_policy_id' => $policy->id]);
    $bed = ipdBed($this, $room);
    $assignment = $this->admissions->admit($this->user, ipdReferral($this), ipdAdmitInput($this, $room, $bed))->currentBedAssignment;
    expect(app(RoomChargeCalculator::class)->calculate($assignment, $assignment->assigned_at->addMinutes(75))['amount'])->toBe('2.00');
});

test('dashboard room policy filters current pages and reduced menu follow existing permissions', function () {
    $room = ipdRoom($this, ['maximum_beds' => 6]);
    foreach (range(1, 4) as $i) {
        ipdBed($this, $room);
    }
    $note = ipdReferral($this);
    foreach (['dashboard', 'rooms', 'policies', 'current'] as $page) {
        $this->get(route('inpatient.'.$page.'.index'))->assertOk();
    }
    $this->get(route('inpatient.rooms.index', ['search' => $room->room_code, 'room_type' => 'shared']))->assertOk()->assertViewHas('records', fn ($rows) => $rows->total() === 1);
    $this->get(route('inpatient.current.index', ['patient' => 'Test Existing', 'priority' => 'urgent']))->assertOk()->assertViewHas('records', fn ($rows) => $rows->total() === 0);
    $this->getJson(route('inpatient.current.index', ['date_from' => '2026-12-09', 'date_to' => '2026-12-08']))->assertUnprocessable();
    expect(app(InpatientDirectory::class)->roomQuery()->find($room->id)->beds_count)->toBe(4);
    $this->seed(InpatientMenuSeeder::class);
    expect(Menu::where('name', 'Inpatient')->sole()->submenus()->orderBy('sort_order')->pluck('name')->all())->toBe(['Dashboard', 'Rooms & Beds', 'Charging Policies', 'Current Inpatients', 'IPD Billing']);
    expect(JournalEntry::count())->toBe(0)->and(ClinicalNote::count())->toBe(1);
});

test('transfer availability and historical records require the appropriate inpatient permissions', function () {
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $admission = $this->admissions->admit($this->user, ipdReferral($this), ipdAdmitInput($this, $room, $bed));
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'inpatient.current.index'))->update(['can_edit' => false]);
    $this->getJson(route('inpatient.availability', ['admission_id' => $admission->id]))->assertForbidden();
    $this->getJson(route('inpatient.current.show', $admission))->assertOk();
    // Prepare historical state in this isolated test; no discharge action is exposed by the module.
    $admission->currentBedAssignment->update(['released_at' => now(), 'released_by' => $this->user->id, 'active_admission_id' => null, 'active_bed_id' => null, 'exclusive_room_id' => null]);
    $bed->update(['status' => 'available']);
    $admission->update(['status' => 'discharged', 'active_patient_id' => null, 'discharged_at' => now(), 'discharged_by' => $this->user->id]);
    $this->getJson(route('inpatient.current.show', $admission))->assertForbidden();
    $this->get(route('inpatient.dashboard.index'))->assertOk()->assertDontSee($admission->admission_number);
});

test('transfer audit failure restores the old bed assignment and its financial snapshot', function () {
    $room = ipdRoom($this);
    $one = ipdBed($this, $room);
    $two = ipdBed($this, $room);
    $admission = $this->admissions->admit($this->user, ipdReferral($this), ipdAdmitInput($this, $room, $one));
    $old = $admission->currentBedAssignment;
    AccountingAuditLog::creating(function ($record) {
        if ($record->action === 'bed_transferred') {
            throw new RuntimeException('Synthetic transfer audit failure');
        }
    });
    try {
        $this->admissions->transfer($this->user, $admission, ['request_key' => (string) Str::uuid(), 'room_id' => $room->id, 'bed_id' => $two->id, 'assigned_at' => now()->toDateTimeString(), 'transfer_reason' => 'Test rollback']);
        $this->fail('Transfer audit must roll back');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toBe('Synthetic transfer audit failure');
    } finally {
        AccountingAuditLog::flushEventListeners();
    }
    expect(InpatientBedAssignment::count())->toBe(1)->and($old->fresh()->released_at)->toBeNull()
        ->and($one->fresh()->status)->toBe('occupied')->and($two->fresh()->status)->toBe('available')
        ->and($old->fresh()->room_base_rate)->toBe('10.00')->and(JournalEntry::count())->toBe(0);
});

test('patient directory opens a dedicated themed admission page while inpatient lists have no intake action', function () {
    $note = ipdReferral($this);
    $patient = $note->consultation->patient;
    $this->get(route('patients.history', $patient))->assertOk()->assertDontSee('Admit as Inpatient')->assertDontSee('patient-admission.js');
    $this->get(route('patients.index'))->assertOk()->assertSee('inpatient-admission')->assertDontSee('patient-admission.js')->assertDontSee('Patient Details')->assertDontSee('data-action="view"', false);
    $this->get(route('patients.inpatient-admission.create', $patient))->assertOk()->assertSee('Patient Admission')->assertSee('patient-admission.js')->assertSee('patient-admission.css')->assertSee('Primary Doctor')->assertSee('Secondary Doctor (optional)')->assertSee('View bed map')->assertSee($patient->uhid)->assertDontSee('name="uhid"', false)->assertDontSee('https://cdn.jsdelivr.net');
    $this->get('/inpatient/requests')->assertNotFound();
    $this->get('/inpatient/admissions')->assertNotFound();
    $this->get('/inpatient/requests/'.$note->id)->assertNotFound();
    foreach (['dashboard', 'rooms', 'policies', 'current'] as $page) {
        $this->get(route('inpatient.'.$page.'.index'))->assertOk()->assertDontSee('Add Admission')->assertDontSee('New Admission')
            ->assertDontSee('id="ipdAdmit"', false);
    }
    $this->postJson('/inpatient/requests/'.$note->id.'/admit', [])->assertNotFound();
    expect(InpatientAdmission::count())->toBe(0)->and(ClinicalNote::count())->toBe(1);
});

test('patient admission context reuses eligible referrals supports selection and preserves source clinical data', function () {
    $one = ipdReferral($this);
    $patient = $one->consultation->patient;
    $two = ipdReferral($this, $patient);
    $draft = ipdReferral($this, $patient);
    $draft->update(['finalized_at' => null]);
    $other = ipdReferral($this);
    $url = route('patients.inpatient-admission.context', $patient);
    $this->getJson($url)->assertOk()->assertJsonPath('selected_referral_id', null)->assertJsonCount(2, 'referrals')
        ->assertJsonPath('patient.uhid', $patient->uhid)->assertJsonPath('now_local', '2026-12-08T12:00:00')
        ->assertJsonFragment(['reason' => 'Existing doctor referral reason', 'priority' => 'urgent', 'referring_doctor' => 'Test Doctor']);
    $this->getJson($url.'?referral_id='.$two->id)->assertOk()->assertJsonPath('selected_referral_id', $two->id);
    $this->getJson($url.'?referral_id='.$other->id)->assertOk()->assertJsonPath('selected_referral_id', null);
    expect($one->fresh()->document)->toBe($one->document)->and(InpatientAdmission::count())->toBe(0);
});

test('referral is optional for active patients while inactive patients remain blocked', function () {
    $note = ipdReferral($this);
    $patient = $note->consultation->patient;
    $url = route('patients.inpatient-admission.context', $patient);
    $this->getJson($url)->assertOk()->assertJsonPath('selected_referral_id', $note->id);
    $note->update(['finalized_at' => null]);
    $this->getJson($url)->assertOk()->assertJsonCount(0, 'referrals')->assertJsonPath('selected_referral_id', null);
    $patient->update(['is_active' => false]);
    $this->getJson($url)->assertUnprocessable()->assertSee('Activate this patient');
});

test('active admission blocks patient form with its number and patient scoped creation rejects foreign referrals', function () {
    $note = ipdReferral($this);
    $other = ipdReferral($this);
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $patient = $note->consultation->patient;
    $input = [...ipdAdmitInput($this, $room, $bed), 'clinical_note_id' => $other->id];
    $this->postJson(route('patients.inpatient-admission.store', $patient), $input)->assertUnprocessable()->assertSee('belonging to this patient');
    expect(InpatientAdmission::count())->toBe(0)->and($bed->fresh()->status)->toBe('available');
    $input['clinical_note_id'] = $note->id;
    $this->postJson(route('patients.inpatient-admission.store', $patient), $input)->assertOk();
    $admission = InpatientAdmission::sole();
    $this->getJson(route('patients.inpatient-admission.context', $patient))->assertUnprocessable()->assertSee($admission->admission_number);
    $this->postJson(route('patients.inpatient-admission.store', $patient), $input)->assertOk();
    expect(InpatientAdmission::count())->toBe(1)->and(InpatientBedAssignment::count())->toBe(1);
});

test('patient intake requires both patient access and the existing admission creation permission', function () {
    $note = ipdReferral($this);
    $patient = $note->consultation->patient;
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $url = route('patients.inpatient-admission.context', $patient);
    $input = [...ipdAdmitInput($this, $room, $bed), 'clinical_note_id' => $note->id];
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'patients.index'))->update(['can_view' => false]);
    $this->getJson($url)->assertForbidden();
    $this->postJson(route('patients.inpatient-admission.store', $patient), $input)->assertForbidden();
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'patients.index'))->update(['can_view' => true]);
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'inpatient.current.index'))->update(['can_create' => false]);
    $this->getJson($url)->assertForbidden();
    $this->postJson(route('patients.inpatient-admission.store', $patient), $input)->assertForbidden();
    $this->get(route('patients.history', $patient))->assertOk()->assertDontSee('Admit as Inpatient');
    expect(InpatientAdmission::count())->toBe(0);
});

test('room choices respect maximum capacity policy dates room status and actual free bed status', function () {
    $valid = ipdRoom($this);
    $free = ipdBed($this, $valid);
    ipdBed($this, $valid, ['status' => 'blocked']);
    $bad = ipdRoom($this);
    ipdBed($this, $bad);
    $bad->update(['status' => 'maintenance']);
    $overflow = ipdRoom($this);
    ipdBed($this, $overflow);
    ipdBed($this, $overflow);
    // Invalid legacy/direct DB configuration must not appear in available choices.
    $overflow->update(['maximum_beds' => 1]);
    $this->getJson(route('inpatient.availability'))->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $valid->id)
        ->assertJsonCount(1, '0.beds')->assertJsonPath('0.beds.0.id', $free->id);
    $this->policy->update(['effective_to' => '2026-12-07']);
    $this->getJson(route('inpatient.availability'))->assertOk()->assertExactJson([]);
    $this->getJson(route('inpatient.availability', ['assignment_date' => '2026-12-07T12:00:00']))->assertOk()->assertJsonCount(1);
    $this->getJson(route('inpatient.availability', ['assignment_date' => '2026-12-09T12:00:00']))->assertUnprocessable();
});

test('removing retired pages transfers only existing intake grants and preserves clinical records', function () {
    $note = ipdReferral($this);
    $menu = Menu::where('name', 'Inpatient')->sole();
    $request = Submenu::create(['menu_id' => $menu->id, 'name' => 'Admission Requests', 'route_name' => 'inpatient.requests.index', 'is_active' => true]);
    $history = Submenu::create(['menu_id' => $menu->id, 'name' => 'Admissions', 'route_name' => 'inpatient.admissions.index', 'is_active' => true]);
    $currentId = Submenu::where('route_name', 'inpatient.current.index')->value('id');
    Permission::where('submenu_id', $currentId)->update(['can_create' => false]);
    Permission::create(['group_id' => $this->user->group_id, 'submenu_id' => $request->id, 'can_view' => true, 'can_create' => true]);
    $other = Group::create(['name' => 'Denied intake', 'is_active' => true]);
    Permission::create(['group_id' => $other->id, 'submenu_id' => $request->id, 'can_view' => true, 'can_create' => false]);
    Permission::create(['group_id' => $other->id, 'submenu_id' => $currentId, 'can_view' => true, 'can_create' => false, 'can_edit' => false]);
    (require database_path('migrations/2026_12_21_120000_remove_inpatient_intake_history_pages.php'))->up();
    expect(Submenu::whereKey([$request->id, $history->id])->count())->toBe(0)
        ->and(Permission::where('submenu_id', $currentId)->where('group_id', $this->user->group_id)->value('can_create'))->toBeTrue()
        ->and(Permission::where('submenu_id', $currentId)->where('group_id', $other->id)->value('can_create'))->toBeFalse()
        ->and(ClinicalNote::find($note->id)->document)->toBe($note->document)->and(Patient::count())->toBe(1);
    $this->seed(InpatientMenuSeeder::class);
    expect($menu->submenus()->count())->toBe(5); // includes IPD Billing
    $this->getJson(route('patients.inpatient-admission.context', $note->consultation->patient))->assertOk();
});

test('admission saves primary and optional secondary doctors and displays them in patient history', function () {
    $employee = Employee::first()->replicate();
    $employee->employee_no = 'IPD-SECONDARY';
    $employee->first_name = 'Secondary';
    $employee->save();
    $secondary = Doctor::create(['employee_id' => $employee->id, 'consultation_fee' => 0, 'is_active' => true]);
    $note = ipdReferral($this);
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $input = [...ipdAdmitInput($this, $room, $bed), 'secondary_doctor_id' => $secondary->id];
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertOk();
    $admission = InpatientAdmission::sole();
    expect($admission->attending_doctor_id)->toBe($this->doctor->id)->and((int) $admission->secondary_doctor_id)->toBe($secondary->id);
    $this->get(route('patients.history', $note->consultation->patient))->assertOk()->assertSee('Inpatient History')->assertSee('Primary Doctor')->assertSee('Secondary Doctor')->assertSee('Secondary Doctor')->assertSee($admission->admission_number);
    $this->getJson(route('inpatient.current.show', $admission))->assertOk()->assertSee('Secondary Doctor');
});

test('doctor validation rejects missing primary duplicate or inactive secondary without an admission', function () {
    $note = ipdReferral($this);
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $input = ipdAdmitInput($this, $room, $bed);
    $this->postJson(ipdPatientAdmissionUrl($note), [...$input, 'attending_doctor_id' => null])->assertUnprocessable();
    $this->postJson(ipdPatientAdmissionUrl($note), [...$input, 'secondary_doctor_id' => $this->doctor->id])->assertUnprocessable();
    $employee = Employee::first()->replicate();
    $employee->employee_no = 'IPD-INACTIVE';
    $employee->save();
    $secondary = Doctor::create(['employee_id' => $employee->id, 'consultation_fee' => 0, 'is_active' => false]);
    $this->postJson(ipdPatientAdmissionUrl($note), [...$input, 'secondary_doctor_id' => $secondary->id])->assertUnprocessable();
    expect(InpatientAdmission::count())->toBe(0)->and($bed->fresh()->status)->toBe('available');
    $this->postJson(ipdPatientAdmissionUrl($note), $input)->assertOk();
    expect(InpatientAdmission::sole()->secondary_doctor_id)->toBeNull();
});

test('permitted direct admission needs no doctor referral and remains atomic and idempotent', function () {
    $patient = Patient::create(['uhid' => 'DIRECT-01', 'first_name' => 'Direct', 'gender' => 'female', 'is_active' => true]);
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $url = route('patients.inpatient-admission.store', $patient);
    $input = [...ipdAdmitInput($this, $room, $bed), 'admission_type' => 'direct', 'admission_reason' => 'Direct admission reason', 'priority' => 'urgent'];
    $this->getJson(route('patients.inpatient-admission.context', $patient))->assertOk()->assertJsonCount(0, 'referrals');
    $this->postJson($url, $input)->assertOk();
    $this->postJson($url, $input)->assertOk();
    $admission = InpatientAdmission::sole();
    expect($admission->clinical_note_id)->toBeNull()->and($admission->consultation_id)->toBeNull()->and($admission->referring_doctor_id)->toBeNull()
        ->and($admission->referral_snapshot)->toBeNull()->and($admission->admission_reason)->toBe('Direct admission reason')->and($admission->priority)->toBe('urgent')
        ->and(ClinicalNote::count())->toBe(0)->and(Consultation::count())->toBe(0)->and(InpatientBedAssignment::count())->toBe(1)->and(JournalEntry::count())->toBe(0);
    $this->getJson(route('inpatient.current.show', $admission))->assertOk()->assertSee('Direct admission reason');
    $this->get(route('inpatient.current.show', [$admission, 'print' => 1]))->assertOk()->assertSee('Direct admission reason');
    $this->postJson($url, [...$input, 'request_key' => (string) Str::uuid()])->assertUnprocessable()->assertSee($admission->admission_number);
});

test('direct admission still requires permission reason priority doctor and a free bed', function () {
    $note = ipdReferral($this);
    $patient = $note->consultation->patient;
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $url = route('patients.inpatient-admission.store', $patient);
    $input = [...ipdAdmitInput($this, $room, $bed), 'admission_type' => 'direct', 'admission_reason' => 'Reason', 'priority' => 'routine'];
    $this->postJson($url, [...$input, 'admission_reason' => '   '])->assertUnprocessable();
    $this->postJson($url, [...$input, 'priority' => 'invalid'])->assertUnprocessable();
    $this->postJson($url, [...$input, 'admission_type' => 'referral'])->assertUnprocessable();
    $bed->update(['status' => 'blocked']);
    $this->postJson($url, $input)->assertUnprocessable();
    Permission::whereHas('submenu', fn ($q) => $q->where('route_name', 'inpatient.current.index'))->update(['can_create' => false]);
    $this->postJson($url, $input)->assertForbidden();
    expect(InpatientAdmission::count())->toBe(0)->and(InpatientBedAssignment::count())->toBe(0);
});

test('admission displays fixed patient identity and cannot update it from submitted values', function () {
    $note = ipdReferral($this);
    $patient = $note->consultation->patient;
    $original = $patient->getRawOriginal();
    $this->get(route('patients.inpatient-admission.create', $patient))->assertOk()->assertSee('<strong data-patient-uhid>', false)
        ->assertSee('<strong data-patient-name>', false)->assertSee('<output data-referring-doctor>', false)
        ->assertDontSee('<input data-patient-name', false)->assertSee('Refresh availability');
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $this->postJson(route('patients.inpatient-admission.store', $patient), [
        ...ipdAdmitInput($this, $room, $bed), 'admission_type' => 'direct', 'admission_reason' => 'Reason', 'priority' => 'routine',
        'patient_id' => 9999, 'uhid' => 'FORGED', 'first_name' => 'Changed', 'full_name' => 'Changed Patient',
    ])->assertOk();
    expect($patient->fresh()->getRawOriginal())->toBe($original)
        ->and(InpatientAdmission::sole()->patient_id)->toBe($patient->id);
});

test('admission doctors must belong to the selected department including after reassignment', function () {
    $otherDepartment = Department::create(['code' => 'IPD-OTHER', 'name' => 'Other Admission Department', 'department_type' => 'clinical', 'has_admission' => true, 'is_active' => true]);
    $employee = Employee::first()->replicate();
    $employee->employee_no = 'IPD-OTHER-DOC';
    $employee->department_id = $otherDepartment->id;
    $employee->save();
    $otherDoctor = Doctor::create(['employee_id' => $employee->id, 'consultation_fee' => 0, 'is_active' => true]);
    $note = ipdReferral($this);
    $patient = $note->consultation->patient;
    $room = ipdRoom($this);
    $bed = ipdBed($this, $room);
    $input = [...ipdAdmitInput($this, $room, $bed), 'admission_type' => 'direct', 'admission_reason' => 'Reason', 'priority' => 'routine'];
    $this->getJson(route('patients.inpatient-admission.context', $patient))->assertOk()
        ->assertJsonFragment(['id' => $otherDoctor->id, 'label' => $employee->full_name, 'department_id' => $otherDepartment->id]);
    $url = route('patients.inpatient-admission.store', $patient);
    $this->postJson($url, [...$input, 'attending_doctor_id' => $otherDoctor->id])->assertUnprocessable()->assertSee('primary doctor assigned to the selected department');
    $this->postJson($url, [...$input, 'secondary_doctor_id' => $otherDoctor->id])->assertUnprocessable()->assertSee('secondary doctor assigned to the selected department');
    $this->doctor->employee->update(['department_id' => $otherDepartment->id]);
    $this->postJson($url, $input)->assertUnprocessable();
    expect(InpatientAdmission::count())->toBe(0)->and($bed->fresh()->status)->toBe('available');
    $this->postJson($url, [...$input, 'department_id' => $otherDepartment->id, 'attending_doctor_id' => $otherDoctor->id, 'secondary_doctor_id' => $this->doctor->id])->assertOk();
    expect(InpatientAdmission::sole()->department_id)->toBe($otherDepartment->id);
});
