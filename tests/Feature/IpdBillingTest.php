<?php

use App\Models\{ClinicalOrder, ClinicalTerm, Department, Doctor, Employee, Group, IpdBill, Menu, Patient, Permission, Submenu, User};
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
    foreach(['2026_10_24_080000_create_diagnostic_masters.php','2026_10_24_100000_create_pathology_masters.php','2026_10_25_120000_create_shared_item_master.php','2026_10_26_180000_create_stores_master.php',
        '2026_10_26_200000_create_goods_receipt_management.php','2026_10_26_220000_create_inventory_ledger.php','2026_11_04_140000_create_clinical_workspace.php','2026_11_06_120000_create_opd_bills.php','2026_11_06_130000_add_discount_to_opd_bill_lines.php',
        '2026_12_08_150000_create_pharmacy_sales.php','2026_12_08_180000_create_inpatient_foundation.php','2026_12_21_130000_add_secondary_doctor_to_inpatient_admissions.php','2026_12_21_140000_allow_direct_inpatient_admission.php',
        '2026_12_21_150000_add_inpatient_intake_details.php','2026_12_21_160000_add_inpatient_admission_deposit.php','2026_12_22_140000_link_service_orders_to_admissions.php','2026_12_22_160000_create_nursing_workspace.php',
        '2026_12_28_100000_add_ipd_service_masters.php','2026_12_29_100000_add_nursing_documents.php'] as $file) (require database_path('migrations/'.$file))->up();
    $this->travelTo(CarbonImmutable::parse('2026-12-22 15:00:00','Africa/Mogadishu'));
    $adminGroup=Group::create(['name'=>'Super Administrator','is_active'=>true]);
    $this->admin=User::create(['group_id'=>$adminGroup->id,'username'=>'billing-admin','password'=>'password','is_active'=>true]);
    $this->seed([InpatientMenuSeeder::class]);
    $reception=Group::create(['name'=>'Receptionist','is_active'=>true]);
    // The billing migration adds Inpatient → IPD Billing and grants it now that the menu and groups exist.
    (require database_path('migrations/2026_12_30_100000_create_ipd_billing.php'))->up();
    $this->reception=User::create(['group_id'=>$reception->id,'username'=>'reception','password'=>'password','is_active'=>true]);
    $dept=Department::create(['code'=>'GEN','name'=>'General Surgery','department_type'=>'clinical','has_admission'=>true,'has_consultation'=>true,'is_active'=>true]);
    foreach(['job_types','job_functions','branches','designations'] as $table)DB::table($table)->insert($table==='job_types'?['name'=>'Test']:['name'=>'Test','code'=>'GEN']);
    $employee=Employee::create(['employee_no'=>'BILL-DOC','first_name'=>'Billing','last_name'=>'Doctor','sex'=>'female','phone'=>'0','employment_status'=>'active','department_id'=>$dept->id,'job_type_id'=>1,'job_function_id'=>1,'branch_id'=>1,'designation_id'=>1]);
    $this->doctor=Doctor::create(['employee_id'=>$employee->id,'consultation_fee'=>0,'is_active'=>true]);
    $this->patient=Patient::create(['uhid'=>'BILL-1','first_name'=>'Billing','last_name'=>'Patient','date_of_birth'=>'1990-01-01','gender'=>'female','mobile_number'=>'0615000000','is_active'=>true]);
    $room=app(RoomManagementService::class)->saveRoom($this->admin,['room_code'=>'GW-1','room_number'=>'1','room_type'=>'shared','maximum_beds'=>2,'billing_basis'=>'per_bed','base_rate'=>'10.00','exclusive_occupancy'=>false,'status'=>'active']);
    $bed=app(RoomManagementService::class)->saveBed($this->admin,$room,['bed_code'=>'GW-1-B1','bed_number'=>'1','status'=>'available']);
    $this->admission=app(AdmissionService::class)->admit($this->admin,null,['request_key'=>(string)Str::uuid(),'room_id'=>$room->id,'bed_id'=>$bed->id,'admission_date'=>now()->subDay()->toDateTimeString(),
        'attending_doctor_id'=>$this->doctor->id,'department_id'=>$dept->id,'admission_type'=>'direct','admission_reason'=>'Billing test','priority'=>'routine'],$this->patient->id);
    $order=fn($kind,$details,$status='pending')=>ClinicalOrder::create(['inpatient_admission_id'=>$this->admission->id,'patient_id'=>$this->patient->id,'doctor_id'=>$this->doctor->id,'kind'=>$kind,
        'selection_key'=>(string)Str::uuid(),'details'=>$details,'status'=>$status,'submitted_by'=>$this->admin->id]);
    $this->dressing=$order('procedure',['id'=>1,'text'=>'Wound dressing','code'=>'BP-1','price'=>'5.00']);
    $this->visit=$order('doctor_visit',['id'=>2,'text'=>'Ward round','price'=>'10.00'],'completed');
    $order('procedure',['id'=>3,'text'=>'Cancelled dressing','price'=>'99.00'],'cancelled');
    $this->medicine=$order('prescription',['id'=>1,'text'=>'Paracetamol 500mg','quantity'=>'10']);
    $this->package=ClinicalTerm::create(['kind'=>'ipd_package','name'=>'Hernia package','code'=>'PKG-1','name_key'=>'hernia package','price'=>420,'is_active'=>true,'created_by'=>$this->admin->id]);
    $this->actingAs($this->reception);
});

test('reception opens IPD Billing from the Inpatient menu and the bill fills from the admission',function(){
    expect(Submenu::where('route_name','inpatient.billing.index')->sole()->menu->name)->toBe('Inpatient')
        ->and(Permission::where('submenu_id',Submenu::where('route_name','inpatient.billing.index')->value('id'))->count())->toBe(2);
    $this->get(route('inpatient.billing.index'))->assertOk()->assertSee($this->admission->admission_number)->assertSee('Make Bill')->assertSee('0615000000');
    $this->get(route('inpatient.billing.index',['state'=>'discharged']))->assertOk()->assertDontSee($this->admission->admission_number);
    $this->get(route('inpatient.billing.index',['name'=>'nobody']))->assertOk()->assertSee('No admissions match');
    $page=$this->get(route('inpatient.billing.show',$this->admission))->assertOk()
        ->assertSeeInOrder(['Bed Charges','Nursing Care','Pathology','Radiology','OT Procedure','Bed Procedure','Package (IPD)','Other Charges','Doctors Visit / Consultation','Pharmacy','Medical Records','Diet Charges'])
        ->assertSee('Wound dressing')->assertSee('Not sold by Pharmacy yet')->assertDontSee('Cancelled dressing')->assertSee('Discharge Approval');
    $built=app(\App\Services\Inpatient\IpdBillService::class)->build($this->admission);
    expect($built['sections']['procedure']['amount'])->toBe(500)->and($built['sections']['doctor_visit']['amount'])->toBe(1000)
        ->and($built['sections']['prescription']['amount'])->toBe(0)->and($built['summary']['patient'])->toBe($built['summary']['bill'])
        ->and($built['summary']['bill'])->toBe($built['sections']['bed']['amount']+1500);
    $this->get(route('inpatient.billing.show',[$this->admission,'print'=>'provisional']))->assertOk()->assertSee('IPD Provisional Bill')->assertDontSee('Wound dressing');
    $this->get(route('inpatient.billing.show',[$this->admission,'print'=>'breakup']))->assertOk()->assertSee('IPD Bill Breakup')->assertSee('Wound dressing');
});

test('add service takes a priced master or a typed service and can be removed',function(){
    $add=fn(array $data)=>$this->post(route('inpatient.billing.services.store',$this->admission),$data+['version'=>IpdBill::first()?->version ?? 0,'quantity'=>1]);
    $add(['category'=>'ipd_package','service_id'=>$this->package->id])->assertSessionHasNoErrors();
    $add(['category'=>'nursing_care','description'=>'Nursing care per day','unit_price'=>'2.50','quantity'=>3])->assertSessionHasNoErrors();
    $add(['category'=>'nursing_care','description'=>'No price'])->assertSessionHasErrors();
    $add(['category'=>'ipd_package','description'=>'Typed package','unit_price'=>'1.00'])->assertSessionHasErrors();
    $add(['category'=>'laboratory','description'=>'Lab','unit_price'=>'1.00'])->assertSessionHasErrors();
    $this->post(route('inpatient.billing.services.store',$this->admission),['version'=>0,'category'=>'diet','description'=>'Stale','unit_price'=>'1.00','quantity'=>1])->assertSessionHasErrors();
    $built=app(\App\Services\Inpatient\IpdBillService::class)->build($this->admission->fresh());
    expect($built['sections']['ipd_package']['amount'])->toBe(42000)->and($built['sections']['nursing_care']['amount'])->toBe(750);
    $this->get(route('inpatient.billing.index'))->assertSee('Modify Bill');
    $line=IpdBill::first()->lines()->where('category','nursing_care')->sole();
    $this->delete(route('inpatient.billing.services.destroy',[$this->admission,$line->id]),['version'=>IpdBill::first()->version])->assertSessionHasNoErrors();
    expect(IpdBill::first()->lines()->where('manual',true)->count())->toBe(1)
        ->and(DB::table('accounting_audit_logs')->where('action','like','ipd_bill_service_%')->count())->toBe(3);
});

test('reception saves line discounts with a reason and the bill keeps them',function(){
    $key='order:'.$this->dressing->id;
    $save=fn(array $data)=>$this->post(route('inpatient.billing.save',$this->admission),$data+['version'=>IpdBill::first()?->version ?? 0]);
    $save(['discounts'=>[$key=>'2.00']])->assertSessionHasErrors();
    $save(['discounts'=>[$key=>'6.00'],'discount_reason'=>'Poor family'])->assertSessionHasErrors();
    $save(['discounts'=>['order:'.$this->medicine->id=>'1.00'],'discount_reason'=>'Poor family'])->assertSessionHasErrors();
    $save(['discounts'=>['order:999999'=>'1.00'],'discount_reason'=>'Poor family'])->assertSessionHasErrors();
    $save(['discounts'=>[$key=>'2.00'],'discount_reason'=>'Poor family'])->assertSessionHasNoErrors();
    $built=app(\App\Services\Inpatient\IpdBillService::class)->build($this->admission->fresh());
    expect($built['sections']['procedure']['net'])->toBe(300)->and($built['summary']['discount'])->toBe(200)
        ->and(IpdBill::first()->discount_reason)->toBe('Poor family')->and(IpdBill::first()->version)->toBe(1);
    $this->post(route('inpatient.billing.save',$this->admission),['version'=>0,'discounts'=>[$key=>'1.00'],'discount_reason'=>'Stale'])->assertSessionHasErrors();
    // Removing every discount clears the reason.
    $save(['discounts'=>[$key=>'0']])->assertSessionHasNoErrors();
    expect(IpdBill::first()->discount_reason)->toBeNull();
});

test('IPD Billing follows its permission row',function(){
    $clerk=User::create(['group_id'=>Group::create(['name'=>'Clerk','is_active'=>true])->id,'username'=>'clerk','password'=>'password','is_active'=>true]);
    $this->actingAs($clerk)->get(route('inpatient.billing.index'))->assertForbidden();
    $this->get(route('inpatient.billing.show',$this->admission))->assertForbidden();
    Permission::create(['group_id'=>$clerk->group_id,'submenu_id'=>Submenu::where('route_name','inpatient.billing.index')->value('id'),'can_view'=>true]);
    $this->get(route('inpatient.billing.show',$this->admission))->assertOk()->assertDontSee('Add Service')->assertDontSee('id="ibDiscount"',false);
    $this->post(route('inpatient.billing.save',$this->admission),['version'=>0])->assertForbidden();
    $this->post(route('inpatient.billing.services.store',$this->admission),['version'=>0,'category'=>'diet','description'=>'Meal','unit_price'=>'1.00','quantity'=>1])->assertForbidden();
});
