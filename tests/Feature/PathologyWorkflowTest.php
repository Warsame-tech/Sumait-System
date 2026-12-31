<?php

use App\Models\{ClinicalOrder, Department, Doctor, Employee, Group, IpdBill, LabOrderTrack, Patient, Permission, Submenu, User};
use App\Services\Inpatient\{AdmissionService, RoomManagementService};
use Carbon\CarbonImmutable;
use Database\Seeders\InpatientMenuSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','cache.default'=>'array','app.timezone'=>'Africa/Mogadishu']);
    DB::purge('sqlite');
    DB::connection()->getPdo()->sqliteCreateFunction('CONCAT_WS',fn($separator,...$parts)=>implode($separator,array_filter($parts,fn($v)=>$v!==null)));
    DB::connection()->getPdo()->sqliteCreateFunction('CONCAT',fn(...$parts)=>implode('',$parts));
    foreach(glob(database_path('migrations/2026_10_2[123]_*.php')) as $file) (require $file)->up();
    foreach(['2026_10_24_080000_create_diagnostic_masters.php','2026_10_24_100000_create_pathology_masters.php','2026_10_25_090000_default_lab_reference_ranges_to_inactive.php','2026_10_25_100000_add_lab_reference_range_approval.php',
        '2026_10_25_120000_create_shared_item_master.php','2026_10_26_180000_create_stores_master.php',
        '2026_10_26_200000_create_goods_receipt_management.php','2026_10_26_220000_create_inventory_ledger.php','2026_11_04_140000_create_clinical_workspace.php','2026_11_06_120000_create_opd_bills.php','2026_11_06_130000_add_discount_to_opd_bill_lines.php',
        '2026_12_08_150000_create_pharmacy_sales.php','2026_12_08_180000_create_inpatient_foundation.php','2026_12_21_130000_add_secondary_doctor_to_inpatient_admissions.php','2026_12_21_140000_allow_direct_inpatient_admission.php',
        '2026_12_21_150000_add_inpatient_intake_details.php','2026_12_21_160000_add_inpatient_admission_deposit.php','2026_12_22_140000_link_service_orders_to_admissions.php','2026_12_22_160000_create_nursing_workspace.php',
        '2026_12_28_100000_add_ipd_service_masters.php','2026_12_29_100000_add_nursing_documents.php'] as $file) (require database_path('migrations/'.$file))->up();
    $this->travelTo(CarbonImmutable::parse('2026-12-22 15:00:00','Africa/Mogadishu'));
    $admin=User::create(['group_id'=>Group::create(['name'=>'Super Administrator','is_active'=>true])->id,'username'=>'lab-admin','password'=>'password','is_active'=>true]);
    $this->seed([InpatientMenuSeeder::class]);
    $labGroup=Group::create(['name'=>'Laboratory Technician','is_active'=>true]);
    Group::create(['name'=>'Receptionist','is_active'=>true]);
    (require database_path('migrations/2026_12_30_100000_create_ipd_billing.php'))->up();
    (require database_path('migrations/2026_12_30_120000_ipd_bill_payments_and_discharge.php'))->up();
    (require database_path('migrations/2026_12_30_140000_create_pathology_workflow.php'))->up();
    $this->lab=User::create(['group_id'=>$labGroup->id,'username'=>'lab','password'=>'password','is_active'=>true]);
    $dept=Department::create(['code'=>'GEN','name'=>'General','department_type'=>'clinical','has_admission'=>true,'has_consultation'=>true,'is_active'=>true]);
    foreach(['job_types','job_functions','branches','designations'] as $table)DB::table($table)->insert($table==='job_types'?['name'=>'Test']:['name'=>'Test','code'=>'GEN']);
    $employee=Employee::create(['employee_no'=>'LAB-DOC','first_name'=>'Lab','last_name'=>'Doctor','sex'=>'female','phone'=>'0','employment_status'=>'active','department_id'=>$dept->id,'job_type_id'=>1,'job_function_id'=>1,'branch_id'=>1,'designation_id'=>1]);
    $doctor=Doctor::create(['employee_id'=>$employee->id,'consultation_fee'=>0,'is_active'=>true]);
    $this->patient=Patient::create(['uhid'=>'LAB-1','first_name'=>'Lab','last_name'=>'Patient','date_of_birth'=>'1990-01-01','gender'=>'male','mobile_number'=>'0615000001','is_active'=>true]);
    $room=app(RoomManagementService::class)->saveRoom($admin,['room_code'=>'GW-1','room_number'=>'1','room_type'=>'shared','maximum_beds'=>2,'billing_basis'=>'per_bed','base_rate'=>'10.00','exclusive_occupancy'=>false,'status'=>'active']);
    $bed=app(RoomManagementService::class)->saveBed($admin,$room,['bed_code'=>'GW-1-B1','bed_number'=>'1','status'=>'available']);
    $this->admission=app(AdmissionService::class)->admit($admin,null,['request_key'=>(string)Str::uuid(),'room_id'=>$room->id,'bed_id'=>$bed->id,'admission_date'=>now()->subDay()->toDateTimeString(),
        'attending_doctor_id'=>$doctor->id,'department_id'=>$dept->id,'admission_type'=>'direct','admission_reason'=>'Lab test','priority'=>'routine'],$this->patient->id);
    $now=now();
    $bioc=DB::table('pathology_groups')->insertGetId(['group_code'=>'BIOC','group_name'=>'Biochemistry','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    $haem=DB::table('pathology_groups')->insertGetId(['group_code'=>'HAEM','group_name'=>'Haematology','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    $this->serum=DB::table('lab_samples')->insertGetId(['sample_code'=>'SER','sample_name'=>'Serum','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    $test=fn($group,$name,$code)=>DB::table('pathology_tests')->insertGetId(['pathology_group_id'=>$group,'lab_sample_id'=>$this->serum,'test_name'=>$name,'service_code'=>$code,'standard_price'=>4,'is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    $sodium=$test($bioc,'Sodium','LAB-NA'); $alt=$test($bioc,'ALT GPT','LAB-ALT'); $hb=$test($haem,'Hb','LAB-HB');
    $param=DB::table('lab_parameters')->insertGetId(['parameter_code'=>'NA','parameter_name'=>'Sodium','unit'=>'mmol/l','result_type'=>'numeric','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    DB::table('pathology_test_parameters')->insert(['pathology_test_id'=>$sodium,'lab_parameter_id'=>$param,'sort_order'=>1,'is_required'=>true,'is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    DB::table('lab_reference_ranges')->insert(['lab_parameter_id'=>$param,'sex'=>'all','lower_limit'=>135,'upper_limit'=>145,'unit'=>'mmol/l','effective_from'=>'2026-01-01','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    $order=fn($id,$text)=>ClinicalOrder::create(['inpatient_admission_id'=>$this->admission->id,'patient_id'=>$this->patient->id,'doctor_id'=>$doctor->id,'kind'=>'laboratory',
        'selection_key'=>(string)Str::uuid(),'details'=>['id'=>$id,'text'=>$text],'status'=>'pending','submitted_by'=>$admin->id]);
    $this->sodium=$order($sodium,'Sodium'); $this->alt=$order($alt,'ALT GPT'); $this->hb=$order($hb,'Hb');
    $this->actingAs($this->lab);
});

test('the Pathology menu has the workflow pages and masters for the laboratory',function(){
    $menu=DB::table('menus')->where('name','Pathology')->sole();
    expect(Submenu::where('menu_id',$menu->id)->orderBy('sort_order')->pluck('name')->all())->toBe(['Sample Collection','Accept / Reject Sample','Result Entry','Approve Result','Print Lab Report','Cancel Lab Request','Discharge Approval From Lab','Sample Types','Injections','Containers'])
        ->and(DB::table('lab_injections')->count())->toBeGreaterThan(2)->and(DB::table('lab_containers')->where('name','Urine Container')->exists())->toBeTrue()
        ->and(DB::table('lab_samples')->where('sample_name','Swab')->exists())->toBeTrue();
    foreach(['collection','accept','results','approve','reports','cancel','discharge','masters.sample_type','masters.injection','masters.container'] as $page) $this->get(route('pathology.'.$page))->assertOk();
    $this->post(route('pathology.masters.injection.store'),['name'=>'7 ml','is_active'=>1])->assertSessionHasNoErrors();
    $this->post(route('pathology.masters.injection.store'),['name'=>'7 ml'])->assertSessionHasErrors();
    $this->post(route('pathology.masters.sample_type.store'),['sample_code'=>'csf','sample_name'=>'CSF'])->assertSessionHasNoErrors();
    expect(DB::table('lab_samples')->where('sample_code','CSF')->exists())->toBeTrue();
    $clerk=User::create(['group_id'=>Group::create(['name'=>'Clerk','is_active'=>true])->id,'username'=>'clerk','password'=>'password','is_active'=>true]);
    $this->actingAs($clerk)->get(route('pathology.collection'))->assertForbidden();
    $this->post(route('pathology.masters.injection.store'),['name'=>'8 ml'])->assertForbidden();
});

test('a sample goes from collection to accepted, results, approval and the printed report',function(){
    $this->get(route('pathology.collection'))->assertSee('LAB-1')->assertSee('Sodium')->assertSee('Hb');
    $this->get(route('pathology.collection.form',$this->sodium))->assertOk()->assertSee('BIOCHEMISTRY')->assertSee('HAEMATOLOGY')->assertSee('Urine Container');
    $row=fn($o,$on=true)=>['selected'=>$on?'1':null,'lab_sample_id'=>$this->serum,'sample_size'=>'3 ml','lab_injection_id'=>DB::table('lab_injections')->value('id'),'lab_container_id'=>null];
    $this->post(route('pathology.collection.store',$this->sodium),['orders'=>[$this->sodium->id=>$row($this->sodium),$this->alt->id=>$row($this->alt),$this->hb->id=>$row($this->hb,false)]])->assertSessionHasNoErrors();
    $na=LabOrderTrack::where('clinical_order_id',$this->sodium->id)->sole();
    expect($na->stage)->toBe('collected')->and($na->sample_no)->toBe('CH2600001')->and(LabOrderTrack::where('clinical_order_id',$this->alt->id)->value('sample_no'))->toBe('CH2600001')
        ->and(LabOrderTrack::where('clinical_order_id',$this->hb->id)->exists())->toBeFalse()->and($this->sodium->fresh()->status)->toBe('processing');
    $this->get(route('pathology.collection'))->assertSee('Hb');
    // Reject: back to collection with the reason; collect again gets a new number.
    $this->post(route('pathology.accept.store'),['sample_no'=>'CH2600001','decision'=>'reject'])->assertSessionHasErrors();
    $this->post(route('pathology.accept.store'),['sample_no'=>'CH2600001','decision'=>'reject','reason'=>'Haemolysed'])->assertSessionHasNoErrors();
    $this->get(route('pathology.collection'))->assertSee('Sample CH2600001: Haemolysed');
    $this->post(route('pathology.collection.store',$this->sodium),['orders'=>[$this->sodium->id=>$row($this->sodium),$this->alt->id=>$row($this->alt)]])->assertSessionHasNoErrors();
    expect($na->fresh()->sample_no)->toBe('CH2600002');
    $this->get(route('pathology.accept'))->assertSee('CH2600002');
    $this->post(route('pathology.accept.store'),['sample_no'=>'CH2600002','decision'=>'accept'])->assertSessionHasNoErrors();
    $this->get(route('pathology.results.form','CH2600002'))->assertOk()->assertSee('mmol/l')->assertSee('135-145');
    $this->post(route('pathology.results.store','CH2600002'),['values'=>[$this->sodium->id=>['p'.DB::table('lab_parameters')->value('id')=>'150']]])->assertSessionHasErrors();
    // Hold ALT: only Sodium is saved.
    $this->post(route('pathology.results.store','CH2600002'),['values'=>[$this->sodium->id=>['p'.DB::table('lab_parameters')->value('id')=>'150']],'hold'=>[$this->alt->id=>1]])->assertSessionHasNoErrors();
    expect($na->fresh()->stage)->toBe('resulted')->and($na->fresh()->results[0]['flag'])->toBe('H')->and(LabOrderTrack::where('clinical_order_id',$this->alt->id)->value('stage'))->toBe('accepted');
    $this->post(route('pathology.results.store','CH2600002'),['values'=>[$this->alt->id=>['result'=>'32']]])->assertSessionHasNoErrors();
    $this->post(route('pathology.approve.advice'),['sample_no'=>'CH2600002','advice'=>'Repeat in 2 days'])->assertSessionHasNoErrors();
    $this->get(route('pathology.approve'))->assertSee('CH2600002')->assertSee('150 H');
    $this->post(route('pathology.approve.store'),['samples'=>['CH2600002']])->assertSessionHasNoErrors();
    $order=$this->sodium->fresh();
    expect($order->status)->toBe('completed')->and($order->result)->toContain('Sodium: 150 mmol/l (normal 135-145) H')->and($order->result)->toContain('Advice: Repeat in 2 days');
    $this->get(route('pathology.reports.print',['orders'=>[$this->sodium->id,$this->alt->id]]))->assertOk()->assertSee('Laboratory Report')->assertSee('Repeat in 2 days')->assertSee('32');
    $this->get(route('pathology.reports.print',['orders'=>[$this->hb->id]]))->assertStatus(422);
});

test('CBC has exactly the 29 parameters and ranges of the analyzer report',function(){
    $now=now();
    $haem=DB::table('pathology_groups')->where('group_code','HAEM')->value('id');
    $cbc=DB::table('pathology_tests')->insertGetId(['pathology_group_id'=>$haem,'lab_sample_id'=>$this->serum,'test_name'=>'Complete Blood Count (CBC)','service_code'=>'LAB-CBC','standard_price'=>5,'is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    $old=DB::table('lab_parameters')->insertGetId(['parameter_code'=>'OLD','parameter_name'=>'Old CBC value','unit'=>'%','result_type'=>'numeric','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    DB::table('pathology_test_parameters')->insert(['pathology_test_id'=>$cbc,'lab_parameter_id'=>$old,'sort_order'=>1,'is_required'=>true,'is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    expect(\Database\Seeders\CbcDifferentialSeeder::apply())->toBe(29)->and(\Database\Seeders\CbcDifferentialSeeder::apply())->toBe(29);
    $active=DB::table('pathology_test_parameters')->where('pathology_test_id',$cbc)->where('is_active',true);
    expect($active->count())->toBe(29)->and(DB::table('lab_reference_ranges')->where('pathology_test_id',$cbc)->where('is_active',true)->count())->toBe(29)
        ->and(DB::table('pathology_test_parameters')->where('lab_parameter_id',$old)->value('is_active'))->toBe(0);
    // Result Entry shows each range with the parameter's decimals; out-of-range values are flagged.
    $order=ClinicalOrder::create(['inpatient_admission_id'=>$this->admission->id,'patient_id'=>$this->patient->id,'doctor_id'=>$this->sodium->doctor_id,'kind'=>'laboratory',
        'selection_key'=>(string)Str::uuid(),'details'=>['id'=>$cbc,'text'=>'CBC'],'status'=>'processing','submitted_by'=>$this->lab->id]);
    LabOrderTrack::create(['clinical_order_id'=>$order->id,'stage'=>'accepted','sample_no'=>'HM2600009','lab_sample_id'=>$this->serum]);
    $this->get(route('pathology.results.form','HM2600009'))->assertOk()->assertSee('Neut%')->assertSee('4.00-10.00')->assertSee('0.108-0.282')->assertSee('100-300')->assertDontSee('Old CBC value');
    $rows=app(\App\Services\Pathology\LabWorkflow::class)->resultSheet('HM2600009')->first()['rows'];
    $values=$rows->mapWithKeys(fn($r)=>[$r['key']=>$r['required']?'5':''])->all();
    $values[$rows->firstWhere('name','WBC')['key']]='12.07';
    $this->post(route('pathology.results.store','HM2600009'),['values'=>[$order->id=>$values]])->assertSessionHasNoErrors();
    $saved=collect(LabOrderTrack::where('clinical_order_id',$order->id)->sole()->results);
    expect($saved->firstWhere('name','WBC')['flag'])->toBe('H')->and($saved->firstWhere('name','Neut%')['flag'])->toBe('L');
});

test('cancel lab request keeps billing correct and discharge approval needs finished tests',function(){
    $this->post(route('pathology.cancel.store',$this->hb),['reason'=>'x'])->assertSessionHasErrors();
    $this->post(route('pathology.cancel.store',$this->hb),['reason'=>'Doctor stopped it'])->assertSessionHasNoErrors();
    expect($this->hb->fresh()->status)->toBe('cancelled');
    $built=app(\App\Services\Inpatient\IpdBillService::class)->build($this->admission->fresh());
    expect(collect($built['sections']['laboratory']['items'])->pluck('description')->implode(' '))->not->toContain('Hb');
    // A test on an OPD bill is cancelled from the OPD bill, not here.
    DB::statement('PRAGMA foreign_keys = OFF');
    DB::table('opd_bill_lines')->insert(['opd_bill_id'=>1,'clinical_order_id'=>$this->alt->id,'service_id'=>1,'service_name'=>'ALT','fee'=>'4.00','discount_amount'=>'0.00']);
    $this->post(route('pathology.cancel.store',$this->alt),['reason'=>'Not needed'])->assertSessionHasErrors();
    // Discharge Approval From Lab: only patients with a Discharge Intimation, and only when no lab test is open.
    $this->get(route('pathology.discharge'))->assertSee('No inpatient has a Discharge Intimation');
    DB::table('nursing_stays')->insert(['inpatient_admission_id'=>$this->admission->id,'discharge_notice'=>true,'expected_discharge_at'=>now(),'updated_by'=>$this->lab->id,'created_at'=>now(),'updated_at'=>now()]);
    $this->get(route('pathology.discharge'))->assertSee($this->admission->admission_number);
    $this->post(route('pathology.discharge.store',$this->admission),['status'=>'approved'])->assertSessionHasErrors();
    ClinicalOrder::whereIn('id',[$this->sodium->id,$this->alt->id])->update(['status'=>'cancelled']);
    $this->post(route('pathology.discharge.store',$this->admission),['status'=>'approved'])->assertSessionHasNoErrors();
    expect(DB::table('lab_discharge_clearances')->value('status'))->toBe('approved');
});
