<?php

use App\Models\{ClinicalNote, ClinicalOrder, Department, Doctor, Employee, Group, Patient, RadiologyOrderTrack, Submenu, User};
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
    $admin=User::create(['group_id'=>Group::create(['name'=>'Super Administrator','is_active'=>true])->id,'username'=>'rad-admin','password'=>'password','is_active'=>true]);
    $this->seed([InpatientMenuSeeder::class]);
    $radGroup=Group::create(['name'=>'Radiology Technician','is_active'=>true]);
    Group::create(['name'=>'Receptionist','is_active'=>true]);
    (require database_path('migrations/2026_12_30_100000_create_ipd_billing.php'))->up();
    (require database_path('migrations/2026_12_30_120000_ipd_bill_payments_and_discharge.php'))->up();
    (require database_path('migrations/2026_12_31_100000_create_radiology_workflow.php'))->up();
    $this->rad=User::create(['group_id'=>$radGroup->id,'username'=>'radiology','password'=>'password','is_active'=>true]);
    $dept=Department::create(['code'=>'GEN','name'=>'General','department_type'=>'clinical','has_admission'=>true,'has_consultation'=>true,'is_active'=>true]);
    foreach(['job_types','job_functions','branches','designations'] as $table)DB::table($table)->insert($table==='job_types'?['name'=>'Test']:['name'=>'Test','code'=>'GEN']);
    $employee=Employee::create(['employee_no'=>'RAD-DOC','first_name'=>'Rad','last_name'=>'Doctor','sex'=>'female','phone'=>'0','employment_status'=>'active','department_id'=>$dept->id,'job_type_id'=>1,'job_function_id'=>1,'branch_id'=>1,'designation_id'=>1]);
    $this->doctor=Doctor::create(['employee_id'=>$employee->id,'consultation_fee'=>0,'is_active'=>true]);
    $this->patient=Patient::create(['uhid'=>'RAD-1','first_name'=>'Rad','last_name'=>'Patient','date_of_birth'=>'1990-01-01','gender'=>'male','mobile_number'=>'0615000001','is_active'=>true]);
    $room=app(RoomManagementService::class)->saveRoom($admin,['room_code'=>'GW-1','room_number'=>'1','room_type'=>'shared','maximum_beds'=>2,'billing_basis'=>'per_bed','base_rate'=>'10.00','exclusive_occupancy'=>false,'status'=>'active']);
    $bed=app(RoomManagementService::class)->saveBed($admin,$room,['bed_code'=>'GW-1-B1','bed_number'=>'1','status'=>'available']);
    $this->admission=app(AdmissionService::class)->admit($admin,null,['request_key'=>(string)Str::uuid(),'room_id'=>$room->id,'bed_id'=>$bed->id,'admission_date'=>now()->subDay()->toDateTimeString(),
        'attending_doctor_id'=>$this->doctor->id,'department_id'=>$dept->id,'admission_type'=>'direct','admission_reason'=>'Imaging','priority'=>'routine'],$this->patient->id);
    $now=now();
    $xray=DB::table('diagnostic_groups')->insertGetId(['group_code'=>'XRAY','group_name'=>'X-Ray','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    $usg=DB::table('diagnostic_groups')->insertGetId(['group_code'=>'USG','group_name'=>'Ultrasound','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    $tpl=DB::table('diagnostic_templates')->insertGetId(['template_code'=>'TPL-CXR','template_name'=>'Chest X-Ray Report','modality'=>'XR','template_content'=>'<p><strong>Lungs:</strong> </p>','is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    $test=fn($group,$name,$code,$template=null)=>DB::table('diagnostic_tests')->insertGetId(['diagnostic_group_id'=>$group,'test_name'=>$name,'service_code'=>$code,'diagnostic_template_id'=>$template,'standard_price'=>15,'is_active'=>true,'created_at'=>$now,'updated_at'=>$now]);
    $this->cxrTest=$test($xray,'Chest X-Ray','XR-CHEST',$tpl); $abd=$test($usg,'Abdominal Ultrasound','USG-ABD');
    $order=fn($id,$text)=>ClinicalOrder::create(['inpatient_admission_id'=>$this->admission->id,'patient_id'=>$this->patient->id,'doctor_id'=>$this->doctor->id,'kind'=>'radiology',
        'selection_key'=>(string)Str::uuid(),'details'=>['id'=>$id,'text'=>$text],'status'=>'pending','submitted_by'=>$admin->id]);
    $this->cxr=$order($this->cxrTest,'Chest X-Ray'); $this->abd=$order($abd,'Abdominal Ultrasound');
    $this->actingAs($this->rad);
});

test('the Radiology menu has the six workflow pages for the radiology technician only',function(){
    $menu=DB::table('menus')->where('name','Radiology')->sole();
    expect(Submenu::where('menu_id',$menu->id)->orderBy('sort_order')->pluck('name')->all())->toBe(['Confirm Request','Report Entry','Approve Report','Print Diagnostic Report','Cancel Diagnostic Request','Discharge Approval From Radiology']);
    foreach(['confirm','entry','approve','print','cancel','discharge'] as $page) $this->get(route('radiology.'.$page))->assertOk()->assertSee('Confirm Request');
    $clerk=User::create(['group_id'=>Group::create(['name'=>'Clerk','is_active'=>true])->id,'username'=>'clerk','password'=>'password','is_active'=>true]);
    $this->actingAs($clerk)->get(route('radiology.confirm'))->assertForbidden();
    $this->post(route('radiology.confirm.store'),['orders'=>[$this->cxr->id]])->assertForbidden();
});

test('a request goes from confirm to report entry, approval and the printed report',function(){
    $this->get(route('radiology.confirm'))->assertSee('RAD-1')->assertSee('Chest X-Ray')->assertSee('Abdominal Ultrasound');
    $this->post(route('radiology.confirm.store'),['orders'=>[]])->assertSessionHasErrors();
    $this->post(route('radiology.confirm.store'),['orders'=>[$this->cxr->id,$this->abd->id]])->assertSessionHasNoErrors();
    expect(RadiologyOrderTrack::where('clinical_order_id',$this->cxr->id)->value('diagnostic_no'))->toBe('XR2600001')
        ->and(RadiologyOrderTrack::where('clinical_order_id',$this->abd->id)->value('diagnostic_no'))->toBe('US2600001')
        ->and($this->cxr->fresh()->status)->toBe('processing');
    // Confirming twice is refused.
    $this->post(route('radiology.confirm.store'),['orders'=>[$this->cxr->id]])->assertSessionHasErrors();
    $this->get(route('radiology.entry'))->assertSee('XR2600001')->assertSee('Enter Report');
    // The report starts from the test's template.
    $this->get(route('radiology.entry.form',$this->cxr))->assertOk()->assertSee('Lungs:',false);
    $this->post(route('radiology.entry.store',$this->cxr),['report'=>'<p> </p>'])->assertSessionHasErrors();
    $this->post(route('radiology.entry.store',$this->cxr),['report'=>'<p><strong>Lungs:</strong> Clear.</p><script>alert(1)</script><p><strong>Impression:</strong> Normal chest.</p>'])->assertSessionHasNoErrors();
    $track=RadiologyOrderTrack::where('clinical_order_id',$this->cxr->id)->sole();
    expect($track->stage)->toBe('resulted')->and($track->report)->not->toContain('script');
    $this->get(route('radiology.approve'))->assertSee('XR2600001');
    $this->post(route('radiology.approve.store'),['orders'=>[$this->cxr->id]])->assertSessionHasNoErrors();
    $order=$this->cxr->fresh();
    expect($order->status)->toBe('completed')->and($order->result)->toBe("Lungs: Clear.\nImpression: Normal chest.")->and($track->fresh()->stage)->toBe('approved');
    $this->get(route('radiology.entry.form',$this->cxr))->assertOk()->assertDontSee('id="rdReport"',false);
    $this->post(route('radiology.entry.store',$this->cxr),['report'=>'<p>Changed</p>'])->assertSessionHasErrors();
    $this->get(route('radiology.print.report',['orders'=>[$this->cxr->id]]))->assertOk()->assertSee('Diagnostic Report')->assertSee('XR2600001')->assertSee('Normal chest.');
    $this->get(route('radiology.print.report',['orders'=>[$this->abd->id]]))->assertStatus(422);
});

test('an emergency consultation request is marked, and cancel and discharge approval keep billing correct',function(){
    $visit=DB::table('consultations')->insertGetId(['consultation_no'=>'CON-1','patient_id'=>$this->patient->id,'doctor_id'=>$this->doctor->id,'consultation_date'=>now(),'visit_type'=>'new',
        'consultation_fee'=>0,'discount_amount'=>0,'status'=>'completed','registered_by'=>$this->rad->id,'created_at'=>now(),'updated_at'=>now()]);
    ClinicalNote::create(['consultation_id'=>$visit,'document'=>['priority'=>'emergency'],'version'=>1,'updated_by'=>$this->rad->id]);
    $opd=ClinicalOrder::create(['consultation_id'=>$visit,'patient_id'=>$this->patient->id,'doctor_id'=>$this->doctor->id,'kind'=>'radiology','selection_key'=>(string)$this->cxrTest,
        'details'=>['id'=>$this->cxrTest,'text'=>'Chest X-Ray OPD'],'status'=>'pending','submitted_by'=>$this->rad->id]);
    $this->get(route('radiology.confirm'))->assertSee('st-emergency',false)->assertSee('Chest X-Ray OPD');
    // A test on an OPD bill is cancelled from the OPD bill, not here.
    DB::statement('PRAGMA foreign_keys = OFF');
    DB::table('opd_bill_lines')->insert(['opd_bill_id'=>1,'clinical_order_id'=>$opd->id,'service_id'=>1,'service_name'=>'CXR','fee'=>'15.00','discount_amount'=>'0.00']);
    $this->post(route('radiology.cancel.store',$opd),['reason'=>'Not needed'])->assertSessionHasErrors();
    $this->post(route('radiology.cancel.store',$this->abd),['reason'=>'x'])->assertSessionHasErrors();
    $this->post(route('radiology.cancel.store',$this->abd),['reason'=>'Doctor stopped it'])->assertSessionHasNoErrors();
    expect($this->abd->fresh()->status)->toBe('cancelled');
    $built=app(\App\Services\Inpatient\IpdBillService::class)->build($this->admission->fresh());
    expect(collect($built['sections']['radiology']['items'] ?? [])->pluck('description')->implode(' '))->not->toContain('Abdominal');
    // Discharge Approval From Radiology: only with a Discharge Intimation, and only when no radiology test is open.
    $this->get(route('radiology.discharge'))->assertSee('Record Not Found');
    DB::table('nursing_stays')->insert(['inpatient_admission_id'=>$this->admission->id,'discharge_notice'=>true,'expected_discharge_at'=>now(),'updated_by'=>$this->rad->id,'created_at'=>now(),'updated_at'=>now()]);
    $this->get(route('radiology.discharge'))->assertSee($this->admission->admission_number);
    $this->post(route('radiology.discharge.store',$this->admission),['status'=>'approved'])->assertSessionHasErrors();
    $this->post(route('radiology.cancel.store',$this->cxr),['reason'=>'Patient refused'])->assertSessionHasNoErrors();
    $this->post(route('radiology.discharge.store',$this->admission),['status'=>'approved'])->assertSessionHasNoErrors();
    expect(DB::table('radiology_discharge_clearances')->value('status'))->toBe('approved');
});
