<?php

use App\Models\{AccountingAuditLog, Bed, ClinicalOrder, ClinicalTerm, Consultation, Department, Doctor, Employee, Group, InpatientAdmission, JournalEntry, Menu, NursingEntry, NursingServiceItem, NursingServiceRequest, Patient, Permission, Room, Store, Submenu, User};
use App\Services\Nursing\{NursingAccess, NursingWorkspace};
use App\Services\Inpatient\{AdmissionService, ChargingPolicyService, RoomManagementService};
use Carbon\CarbonImmutable;
use Database\Seeders\{InpatientMenuSeeder, NursingMenuSeeder};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

beforeEach(function () {
    config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','cache.default'=>'array','app.timezone'=>'Africa/Mogadishu']);
    DB::purge('sqlite');
    DB::connection()->getPdo()->sqliteCreateFunction('CONCAT_WS',fn($separator,...$parts)=>implode($separator,array_filter($parts,fn($v)=>$v!==null)));
    DB::connection()->getPdo()->sqliteCreateFunction('CONCAT',fn(...$parts)=>implode('',$parts));
    foreach(glob(database_path('migrations/2026_10_2[123]_*.php')) as $file) (require $file)->up();
    foreach(['2026_10_24_080000_create_diagnostic_masters.php','2026_10_24_100000_create_pathology_masters.php','2026_10_25_120000_create_shared_item_master.php','2026_10_26_180000_create_stores_master.php',
        '2026_10_26_200000_create_goods_receipt_management.php','2026_10_26_220000_create_inventory_ledger.php','2026_11_04_140000_create_clinical_workspace.php','2026_11_06_120000_create_opd_bills.php','2026_11_06_130000_add_discount_to_opd_bill_lines.php',
        '2026_12_08_150000_create_pharmacy_sales.php','2026_12_08_180000_create_inpatient_foundation.php','2026_12_21_130000_add_secondary_doctor_to_inpatient_admissions.php','2026_12_21_140000_allow_direct_inpatient_admission.php',
        '2026_12_21_150000_add_inpatient_intake_details.php','2026_12_21_160000_add_inpatient_admission_deposit.php','2026_12_22_140000_link_service_orders_to_admissions.php','2026_12_22_160000_create_nursing_workspace.php','2026_12_29_100000_add_nursing_documents.php'] as $file) (require database_path('migrations/'.$file))->up();
    $this->travelTo(CarbonImmutable::parse('2026-12-22 15:00:00','Africa/Mogadishu'));
    $adminGroup=Group::create(['name'=>'Super Administrator','is_active'=>true]);
    $this->admin=User::create(['group_id'=>$adminGroup->id,'username'=>'nursing-admin','password'=>'password','is_active'=>true]);
    $this->seed([InpatientMenuSeeder::class,NursingMenuSeeder::class]);
    $this->dept=Department::create(['code'=>'NUR','name'=>'Inpatient Department','department_type'=>'clinical','has_admission'=>true,'has_consultation'=>true,'is_active'=>true]);
    foreach(['job_types','job_functions','branches','designations'] as $table)DB::table($table)->insert($table==='job_types'?['name'=>'Test']:['name'=>'Test','code'=>'NUR']);
    $employee=Employee::create(['employee_no'=>'NUR-DOC','first_name'=>'Assigned','last_name'=>'Doctor','sex'=>'female','phone'=>'0','employment_status'=>'active','department_id'=>$this->dept->id,'job_type_id'=>1,'job_function_id'=>1,'branch_id'=>1,'designation_id'=>1]);
    $this->doctor=Doctor::create(['employee_id'=>$employee->id,'consultation_fee'=>0,'is_active'=>true]);
    $this->patient=Patient::create(['uhid'=>'NUR-TEST','first_name'=>'Existing','last_name'=>'Patient','date_of_birth'=>'1990-01-01','gender'=>'female','mobile_number'=>'0','is_active'=>true]);
    $this->room=app(RoomManagementService::class)->saveRoom($this->admin,['room_code'=>'NUR-R1','room_number'=>'1','room_type'=>'shared','maximum_beds'=>2,'billing_basis'=>'per_bed','base_rate'=>'10.00','exclusive_occupancy'=>false,'status'=>'active']);
    $this->bed=app(RoomManagementService::class)->saveBed($this->admin,$this->room,['bed_code'=>'NUR-B1','bed_number'=>'1','status'=>'available']);
    $this->emptyBed=app(RoomManagementService::class)->saveBed($this->admin,$this->room,['bed_code'=>'NUR-B2','bed_number'=>'2','status'=>'available']);
    $this->admission=app(AdmissionService::class)->admit($this->admin,null,['request_key'=>(string)Str::uuid(),'room_id'=>$this->room->id,'bed_id'=>$this->bed->id,'admission_date'=>now()->subDay()->toDateTimeString(),
        'attending_doctor_id'=>$this->doctor->id,'department_id'=>$this->dept->id,'admission_type'=>'direct','admission_reason'=>'Existing admission','priority'=>'routine'], $this->patient->id);
    $group=Group::create(['name'=>'Nursing Test','is_active'=>true]);
    $this->nurse=User::create(['group_id'=>$group->id,'username'=>'nurse','password'=>'password','is_active'=>true]);
    // One Nursing Dashboard grant covers charts, service requests and the daily activity sheet.
    Permission::create(['group_id'=>$group->id,'submenu_id'=>Submenu::where('route_name','nursing.dashboard.index')->value('id'),'can_view'=>true,'can_create'=>true,'can_edit'=>true]);
    DB::table('nursing_room_access')->insert(['user_id'=>$this->nurse->id,'room_id'=>$this->room->id,'granted_by'=>$this->admin->id,'created_at'=>now(),'updated_at'=>now()]);
    $this->workspace=app(NursingWorkspace::class);
    $this->procedure=DB::table('clinical_terms')->insertGetId(['kind'=>'procedure','name'=>'Existing procedure','name_key'=>'existing procedure','is_active'=>true,'created_by'=>$this->admin->id,'created_at'=>now(),'updated_at'=>now()]);
    $this->actingAs($this->nurse);
});

function nursingEntryInput(array $overrides=[]): array {return array_replace(['request_key'=>(string)Str::uuid(),'kind'=>'note','recorded_at'=>now()->toDateTimeString(),'notes'=>'Actual recorded nursing observation.'], $overrides);}
function nursingRequestInput($t,array $overrides=[]):array {return array_replace(['request_key'=>(string)Str::uuid(),'doctor_id'=>$t->doctor->id,'items'=>[['kind'=>'procedure','id'=>$t->procedure]]],$overrides);}
function nursingGrant($user,string $page,array $fields):void { $page=in_array($page,NursingAccess::DASHBOARD_PAGES,true)?'dashboard':$page; Permission::where('group_id',$user->group_id)->where('submenu_id',Submenu::where('route_name','nursing.'.$page.'.index')->value('id'))->update($fields); }

test('nursing dashboard uses actual assigned beds and shows an admission chart in the existing theme',function(){
    $response=$this->get(route('nursing.dashboard.index'))->assertOk()->assertSee('Nursing Dashboard')->assertSee('NUR-TEST');
    expect($response->viewData('counts')->all())->toMatchArray(['occupied'=>1,'available'=>1]);
    $this->get(route('nursing.chart.show',$this->admission))->assertOk()->assertSee('Existing Patient')->assertSee('Record Vitals')->assertSee('Admission Service Requests')->assertDontSee('Service Charges &amp; Amount Due',false);
    $this->get(route('nursing.chart.index'))->assertRedirect('/nursing');$this->get(route('nursing.requests.index'))->assertRedirect('/nursing');
    $this->get(route('nursing.dashboard.index',['search'=>'Existing Patient']))->assertOk()->assertSee('NUR-TEST');
    $board=$this->get(route('nursing.dashboard.index',['view'=>'beds','search'=>'NUR-TEST']))->assertOk();
    expect($board->viewData('visibleBeds'))->toHaveCount(1);
});

test('nursing room authorization prevents direct URL and mutation leaks even with menu permissions',function(){
    DB::table('nursing_room_access')->where('user_id',$this->nurse->id)->delete();
    $response=$this->get(route('nursing.dashboard.index'))->assertOk()->assertDontSee('NUR-TEST')->assertSee('No rooms are assigned');
    expect($response->viewData('counts'))->toHaveCount(0);
    $this->get(route('nursing.chart.show',$this->admission))->assertForbidden();
    $this->getJson(route('nursing.catalog',$this->admission).'?kind=procedure')->assertForbidden();
    $this->post(route('nursing.entries.store',$this->admission),nursingEntryInput())->assertForbidden();
    $this->post(route('nursing.services.store',$this->admission),nursingRequestInput($this))->assertForbidden();
    $this->get(route('nursing.access.index'))->assertForbidden();
    expect(NursingEntry::count())->toBe(0)->and(NursingServiceRequest::count())->toBe(0);
});

test('nursing entries are signed immutable admission scoped idempotent and use EAT times',function(){
    $input=nursingEntryInput(['kind'=>'vitals','temperature'=>'36.7','pulse'=>76,'spo2'=>99]);
    $entry=$this->workspace->entry($this->nurse,$this->admission,$input);
    $again=$this->workspace->entry($this->nurse,$this->admission,$input);
    expect($again->id)->toBe($entry->id)->and(NursingEntry::count())->toBe(1)->and($entry->created_by)->toBe($this->nurse->id)->and($entry->recorded_at->format('H:i:s'))->toBe('15:00:00');
    expect(fn()=>$entry->update(['content'=>['notes'=>'Changed']]))->toThrow(DomainException::class);
    expect(fn()=>$this->workspace->entry($this->nurse,$this->admission,array_replace($input,['pulse'=>80])))->toThrow(HttpException::class);
    $response=$this->get(route('nursing.chart.show',$this->admission))->assertOk()->assertSee('36.7')->assertSee('22 Dec 2026 15:00:00');
    expect(JournalEntry::count())->toBe(0)->and(ClinicalOrder::count())->toBe(0);
});

test('corrections append a new entry without replacing original signed records',function(){
    $first=$this->workspace->entry($this->nurse,$this->admission,nursingEntryInput());$original=$first->fresh()->getRawOriginal();
    $next=$this->workspace->entry($this->nurse,$this->admission,nursingEntryInput(['supersedes_id'=>$first->id,'correction_reason'=>'Corrected transcription','notes'=>'Correct observation']));
    expect($next->supersedes_id)->toBe($first->id)->and($first->fresh()->getRawOriginal())->toBe($original)->and(NursingEntry::count())->toBe(2);
    expect(fn()=>$this->workspace->entry($this->nurse,$this->admission,nursingEntryInput(['recorded_at'=>now()->subDays(3)->toDateTimeString()])))->toThrow(HttpException::class);
});

test('discharge intimation changes board status without discharge bed release or accounting',function(){
    $before=$this->admission->fresh()->getRawOriginal();$bed=$this->bed->fresh()->getRawOriginal();
    $this->workspace->notice($this->nurse,$this->admission,['version'=>0,'discharge_notice'=>true,'expected_discharge_at'=>now()->addHour()->toDateTimeString(),'reason'=>'Medical team notified']);
    $r=$this->get(route('nursing.dashboard.index'))->assertOk();expect($r->viewData('counts')->get('discharge_notice'))->toBe(1);
    expect($this->admission->fresh()->getRawOriginal())->toBe($before)->and($this->bed->fresh()->getRawOriginal())->toBe($bed)->and(JournalEntry::count())->toBe(0);
    expect(fn()=>$this->workspace->notice($this->nurse,$this->admission,['version'=>0,'discharge_notice'=>false,'reason'=>'Withdrawn']))->toThrow(HttpException::class);
    $this->workspace->notice($this->nurse,$this->admission,['version'=>1,'discharge_notice'=>false,'reason'=>'Medical team withdrew notice']);
    expect((bool)DB::table('nursing_stays')->value('discharge_notice'))->toBeFalse();
});

test('approve sends nursing requests straight to the existing admission order queue exactly once with no fake outpatient visit',function(){
    $oldVisit=Consultation::create(['consultation_no'=>'OLD-OPD','patient_id'=>$this->patient->id,'doctor_id'=>$this->doctor->id,'consultation_date'=>now()->subDays(10),'visit_type'=>'first_visit','status'=>'completed','consultation_fee'=>0,'discount_amount'=>0,'registered_by'=>$this->admin->id]);
    $old=ClinicalOrder::create(['consultation_id'=>$oldVisit->id,'patient_id'=>$this->patient->id,'doctor_id'=>$this->doctor->id,'kind'=>'procedure','selection_key'=>(string)$this->procedure,'details'=>['text'=>'Original outpatient procedure'],'submitted_by'=>$this->admin->id]);$original=$old->fresh()->getRawOriginal();
    $input=nursingRequestInput($this);$request=$this->workspace->request($this->nurse,$this->admission,$input);
    // Approve is final: no second person approves, and sending the same request again changes nothing.
    expect($this->workspace->request($this->nurse,$this->admission,$input)->id)->toBe($request->id)->and(ClinicalOrder::count())->toBe(2);
    $item=$request->items()->sole();
    expect($item->status)->toBe('approved')->and($item->reviewed_by)->toBe($this->nurse->id)->and(AccountingAuditLog::where('action','service_approved')->count())->toBe(1);
    $order=$item->order;
    expect($order->inpatient_admission_id)->toBe($this->admission->id)->and($order->consultation_id)->toBeNull()->and($order->reference)->toStartWith('IPD-PRO-')->and($order->doctor_id)->toBe($this->doctor->id)->and($order->submitted_by)->toBe($this->nurse->id)
        ->and(Consultation::count())->toBe(1)->and(JournalEntry::count())->toBe(0)->and($old->fresh()->getRawOriginal())->toBe($original);
    $this->get(route('nursing.chart.show',$this->admission))->assertOk()->assertSee('IPD-PRO-')->assertDontSee('Original outpatient procedure');
});

test('invalid duplicate and unsupported service requests roll back the whole request batch',function(){
    $input=nursingRequestInput($this);$input['items'][]=$input['items'][0];
    expect(fn()=>$this->workspace->request($this->nurse,$this->admission,$input))->toThrow(HttpException::class);
    expect(NursingServiceRequest::count())->toBe(0)->and(NursingServiceItem::count())->toBe(0);
    DB::table('clinical_terms')->where('id',$this->procedure)->update(['is_active'=>false]);
    expect(fn()=>$this->workspace->request($this->nurse,$this->admission,nursingRequestInput($this)))->toThrow(HttpException::class);
    expect(NursingServiceRequest::count())->toBe(0);
    $this->postJson(route('nursing.services.store',$this->admission),nursingRequestInput($this,['items'=>[['kind'=>'package','id'=>1]]]))->assertUnprocessable();
});

test('services cannot be approved after the admission ends',function(){
    $this->admission->update(['status'=>'discharged','active_patient_id'=>null,'discharged_at'=>now()]);
    expect(fn()=>$this->workspace->request($this->nurse,$this->admission,nursingRequestInput($this)))->toThrow(HttpException::class);
    expect(fn()=>$this->workspace->entry($this->nurse,$this->admission,nursingEntryInput()))->toThrow(HttpException::class);
    expect(ClinicalOrder::count())->toBe(0)->and(NursingServiceRequest::count())->toBe(0);
    $this->get(route('nursing.chart.show',$this->admission))->assertOk()->assertSee('The chart is read only.')->assertDontSee('Save Record');
});

test('room grants are audited and regular users cannot grant themselves room access',function(){
    $this->post(route('nursing.access.store'),['user_id'=>$this->nurse->id,'room_ids'=>[]])->assertForbidden();
    $this->actingAs($this->admin)->get(route('nursing.access.index',['user_id'=>$this->nurse->id]))->assertOk()->assertSee('Save Room Access');
    $this->post(route('nursing.access.store'),['user_id'=>$this->nurse->id,'room_ids'=>[]])->assertRedirect();
    expect(app(NursingAccess::class)->rooms($this->nurse)->count())->toBe(0)->and(AccountingAuditLog::where('module','nursing')->where('action','room_access_changed')->count())->toBe(1);
});

test('bed transfer reuses the atomic assignment service and respects destination room access',function(){
    $sub=Submenu::where('route_name','inpatient.current.index')->sole();Permission::create(['group_id'=>$this->nurse->group_id,'submenu_id'=>$sub->id,'can_view'=>true,'can_edit'=>true]);
    $this->post(route('nursing.transfer',$this->admission),['request_key'=>(string)Str::uuid(),'room_id'=>$this->room->id,'bed_id'=>$this->emptyBed->id,'assigned_at'=>now()->toDateTimeString(),'transfer_reason'=>'Actual move requested'])->assertRedirect();
    expect($this->admission->currentBedAssignment()->sole()->bed_id)->toBe($this->emptyBed->id)->and($this->bed->fresh()->status)->toBe('available')->and($this->emptyBed->fresh()->status)->toBe('occupied');
});

test('existing pathology and imaging masters feed their service queues and admission history',function(){
    $group=\App\Models\PathologyGroup::create(['group_code'=>'N-LAB','group_name'=>'Existing Lab','department_id'=>$this->dept->id,'is_active'=>true]);
    $sample=\App\Models\LabSample::create(['sample_code'=>'N-SAMPLE','sample_name'=>'Existing sample','is_active'=>true]);
    $test=\App\Models\PathologyTest::create(['pathology_group_id'=>$group->id,'lab_sample_id'=>$sample->id,'test_name'=>'Actual lab master test','service_code'=>'N-LAB-1','standard_price'=>'8.00','is_active'=>true]);
    $imagingGroup=\App\Models\DiagnosticGroup::create(['group_code'=>'N-IMG','group_name'=>'Existing Imaging','is_active'=>true]);
    $imaging=\App\Models\DiagnosticTest::create(['diagnostic_group_id'=>$imagingGroup->id,'test_name'=>'Actual imaging master test','service_code'=>'N-IMG-1','standard_price'=>'12.00','is_active'=>true]);
    $this->getJson(route('nursing.catalog',$this->admission).'?kind=laboratory&search=master')->assertOk()->assertJsonPath('0.id',$test->id);
    $request=$this->workspace->request($this->nurse,$this->admission,nursingRequestInput($this,['items'=>[['kind'=>'laboratory','id'=>$test->id],['kind'=>'radiology','id'=>$imaging->id]]]));
    $this->seed(\Database\Seeders\ClinicalWorkspaceMenuSeeder::class);
    foreach($request->items as $item){
        $sent=$this->workspace->review($this->admin,$this->admission,$item,['version'=>1,'decision'=>'approve']);
        $sub=Submenu::where('route_name','clinical.orders.'.$item->kind)->sole();Permission::create(['group_id'=>$this->admin->group_id,'submenu_id'=>$sub->id,'can_view'=>true,'can_edit'=>true]);
        $this->actingAs($this->admin)->getJson(route('clinical.orders.'.$item->kind),['X-Requested-With'=>'XMLHttpRequest'])->assertOk()->assertJsonPath('data.0.reference',$sent->order->reference);
        $this->putJson(route('clinical.orders.'.$item->kind.'.update',$sent->order),['version'=>1,'status'=>'completed','result'=>'Actual recorded test result'])->assertOk();
    }
    expect(ClinicalOrder::where('inpatient_admission_id',$this->admission->id)->count())->toBe(2)->and(Consultation::count())->toBe(0)->and(JournalEntry::count())->toBe(0);
    $summary=app(\App\Services\Reports\PatientHistoryAmounts::class)->forAdmission($this->admission,['amount'=>'10.00']);
    expect($summary['pending_count'])->toBe(2)->and($summary['charged'])->toBe('0.00');
});

test('approved medicines go straight to the existing pharmacy dispensing page without a consultation',function(){
    $category=\App\Models\ItemCategory::create(['name'=>'Nursing Test Medicines','code'=>'N-MED','is_active'=>true]);
    $medicine=\App\Models\Item::create(['item_code'=>'N-MED-1','name'=>'Existing master medicine','item_type'=>'medicine','unit'=>'Tablet','item_category_id'=>$category->id,'selling_price'=>'1.00','is_active'=>true,'is_stock_item'=>true]);
    $store=Store::create(['store_code'=>'N-PH','name'=>'Existing Pharmacy','store_type'=>'pharmacy','is_active'=>true]);
    $request=$this->workspace->request($this->nurse,$this->admission,nursingRequestInput($this,['items'=>[['kind'=>'prescription','id'=>$medicine->id,'store_id'=>$store->id,'quantity'=>2,'days'=>1,'instructions'=>'Recorded prescriber instructions']]]));
    $sent=$request->items()->sole();
    expect($sent->status)->toBe('approved')->and($sent->order->consultation_id)->toBeNull()->and($sent->order->doctor_id)->toBe($this->doctor->id)
        ->and($sent->order->submitted_by)->toBe($this->nurse->id)->and(DB::table('inventory_movements')->count())->toBe(0);
    $this->seed(\Database\Seeders\PharmacyMenuSeeder::class);
    $inventoryMenu=Menu::firstOrCreate(['name'=>'Procurement'],['is_active'=>true]);
    $inventorySub=Submenu::create(['menu_id'=>$inventoryMenu->id,'name'=>'Inventory','route_name'=>'procurement.inventory.index','is_active'=>true]);
    Permission::create(['group_id'=>$this->admin->group_id,'submenu_id'=>$inventorySub->id,'can_view'=>true]);
    $this->actingAs($this->admin)->get(route('pharmacy.requests.index'))->assertOk()->assertSee($this->admission->admission_number);
    $this->get(route('pharmacy.sales.create',['order_id'=>$sent->clinical_order_id,'store_id'=>$store->id]))->assertOk()->assertSee('Existing master medicine')->assertSee('Assigned Doctor')->assertSee('Doctor Prescription');
    expect(Consultation::count())->toBe(0)->and(JournalEntry::count())->toBe(0);
});

test('doctor transfer validates dependent doctors preserves original service ownership and is idempotent',function(){
    $employee=Employee::create(['employee_no'=>'NUR-DOC2','first_name'=>'New','last_name'=>'Doctor','sex'=>'female','phone'=>'0','employment_status'=>'active','department_id'=>$this->dept->id,'job_type_id'=>1,'job_function_id'=>1,'branch_id'=>1,'designation_id'=>1]);
    $doctor=Doctor::create(['employee_id'=>$employee->id,'consultation_fee'=>0,'is_active'=>true]);
    $input=['request_key'=>(string)Str::uuid(),'department_id'=>$this->dept->id,'attending_doctor_id'=>$doctor->id,'effective_at'=>now()->toDateTimeString(),'reason'=>'Clinical team handover'];
    $this->workspace->transferDoctor($this->admin,$this->admission,$input);$this->workspace->transferDoctor($this->admin,$this->admission,$input);
    expect($this->admission->fresh()->attending_doctor_id)->toBe($doctor->id)->and(DB::table('nursing_doctor_transfers')->count())->toBe(1);
    expect(fn()=>$this->workspace->transferDoctor($this->admin,$this->admission,array_replace($input,['attending_doctor_id'=>$this->doctor->id])))->toThrow(HttpException::class);
    $doctor->update(['is_active'=>false]);
    expect(fn()=>$this->workspace->transferDoctor($this->admin,$this->admission,array_replace($input,['request_key'=>(string)Str::uuid()])))->toThrow(HttpException::class);
});

test('service request window shows all eight categories and sends new service masters to the order queue on approve',function(){
    (require database_path('migrations/2026_12_28_100000_add_ipd_service_masters.php'))->up();
    $ot=ClinicalTerm::create(['kind'=>'ot_procedure','name'=>'Appendectomy','code'=>'OT-1','name_key'=>'appendectomy','price'=>350,'is_active'=>true,'created_by'=>$this->admin->id]);
    $this->get(route('nursing.dashboard.index'))->assertOk()->assertSee('data-service-request="'.$this->admission->id.'"',false)->assertSee('Select Service')->assertSee('Please Add Service.');
    $panel=$this->getJson(route('nursing.services.panel',$this->admission))->assertOk()->assertJsonPath('admission.number',$this->admission->admission_number)
        ->assertJsonPath('can_create',true)->assertJsonPath('can_approve',false)->assertJsonPath('doctors.0.id',$this->doctor->id);
    expect(collect($panel->json('groups'))->pluck('label')->all())->toBe(['Pathology','Radiology','OT Procedure','Bed Procedure','Package (IPD)','Other Charges','Doctors Visit / Consultation','Pharmacy']);
    $this->getJson(route('nursing.catalog',$this->admission).'?kind=ot_procedure&search=append')->assertOk()->assertJsonPath('0.id',$ot->id);
    $this->postJson(route('nursing.services.store',$this->admission),nursingRequestInput($this,['items'=>[['kind'=>'ipd_package','id'=>$ot->id]]]))->assertStatus(422);
    $this->postJson(route('nursing.services.store',$this->admission),nursingRequestInput($this,['items'=>[['kind'=>'ot_procedure','id'=>$ot->id,'notes'=>'Booked for theatre']]]))->assertOk()->assertJsonPath('message','Saved successfully.');
    $item=NursingServiceItem::sole();
    expect($item->kind)->toBe('ot_procedure')->and($item->details['text'])->toBe('Appendectomy')->and($item->details['request_notes'])->toBe('Booked for theatre')->and($item->status)->toBe('approved');
    $panel=$this->getJson(route('nursing.services.panel',$this->admission))->assertOk();
    expect(collect($panel->json('groups'))->firstWhere('kind','ot_procedure')['items'][0])->toMatchArray(['status'=>'approved','review_url'=>null]);
    $order=$item->order;
    expect($order->kind)->toBe('ot_procedure')->and($order->reference)->toStartWith('IPD-OTP-')->and($order->inpatient_admission_id)->toBe($this->admission->id)->and(JournalEntry::count())->toBe(0);
    expect(ClinicalOrder::QUEUES['procedure'])->toContain('ot_procedure');
    $this->get(route('nursing.chart.show',$this->admission))->assertOk()->assertSee('IPD-OTP-')->assertSee('OT Procedure');
});
test('assigned doctors send services from the doctor dashboard window and review only older waiting requests addressed to them',function(){
    (require database_path('migrations/2026_12_28_100000_add_ipd_service_masters.php'))->up();
    $this->mock(\App\Services\DashboardAccessService::class,function($m){ $m->shouldReceive('isActiveUser')->andReturn(true); $m->shouldReceive('canAccess')->andReturn(true); });
    $visit=ClinicalTerm::create(['kind'=>'doctor_visit','name'=>'Ward round','code'=>'DV-1','name_key'=>'ward round','price'=>10,'is_active'=>true,'created_by'=>$this->admin->id]);
    $doctorUser=User::create(['employee_id'=>$this->doctor->employee_id,'group_id'=>$this->nurse->group_id,'username'=>'ward-doctor','password'=>'password','is_active'=>true]);
    $otherEmployee=Employee::create(['employee_no'=>'NUR-DOC3','first_name'=>'Other','last_name'=>'Doctor','sex'=>'male','phone'=>'0','employment_status'=>'active','department_id'=>$this->dept->id,'job_type_id'=>1,'job_function_id'=>1,'branch_id'=>1,'designation_id'=>1]);
    $other=Doctor::create(['employee_id'=>$otherEmployee->id,'consultation_fee'=>0,'is_active'=>true]);
    $otherUser=User::create(['employee_id'=>$otherEmployee->id,'group_id'=>$this->nurse->group_id,'username'=>'other-doctor','password'=>'password','is_active'=>true]);
    // Requests saved before Approve became final still wait for review.
    $waiting=function($doctor,$kind,$id){ $r=NursingServiceRequest::create(['request_key'=>(string)Str::uuid(),'inpatient_admission_id'=>$this->admission->id,'doctor_id'=>$doctor->id,'payload_hash'=>'legacy','requested_by'=>$this->nurse->id]);
        $text=$kind==='procedure'?'Existing procedure':'Ward round'; return $r->items()->create(['kind'=>$kind,'service_id'=>$id,'details'=>['text'=>$text,'request_notes'=>'']])->fresh(); };
    $nurseItem=$waiting($this->doctor,'procedure',$this->procedure);
    // An unassigned doctor and a user without a doctor record see nothing.
    $this->actingAs($otherUser)->getJson(route('clinical.doctor-inpatients.panel',$this->admission))->assertForbidden();
    $this->postJson(route('clinical.doctor-inpatients.store',$this->admission),['request_key'=>(string)Str::uuid(),'items'=>[['kind'=>'doctor_visit','id'=>$visit->id]]])->assertForbidden();
    $this->actingAs($this->nurse)->getJson(route('clinical.doctor-inpatients.panel',$this->admission))->assertForbidden();
    $panel=$this->actingAs($doctorUser)->getJson(route('clinical.doctor-inpatients.panel',$this->admission))->assertOk()
        ->assertJsonPath('auto_send',true)->assertJsonPath('can_create',true)->assertJsonPath('doctors.0.id',$this->doctor->id)->assertJsonCount(1,'doctors');
    expect(collect($panel->json('groups'))->firstWhere('kind','procedure')['items'][0]['review_url'])->toBe(route('clinical.doctor-inpatients.review',[$this->admission,$nurseItem]));
    $this->getJson(route('clinical.doctor-inpatients.catalog',$this->admission).'?kind=doctor_visit&search=ward')->assertOk()->assertJsonPath('0.id',$visit->id);
    // The doctor_id sent by the browser is ignored: the signed-in doctor orders for themself.
    $this->postJson(route('clinical.doctor-inpatients.store',$this->admission),['request_key'=>(string)Str::uuid(),'doctor_id'=>$other->id,'items'=>[['kind'=>'doctor_visit','id'=>$visit->id]]])
        ->assertOk()->assertJsonPath('message','Sent to the service queues.');
    $order=ClinicalOrder::where('kind','doctor_visit')->sole();
    expect($order->doctor_id)->toBe($this->doctor->id)->and($order->reference)->toStartWith('IPD-DRV-')->and($order->submitted_by)->toBe($doctorUser->id)
        ->and(NursingServiceItem::where('clinical_order_id',$order->id)->sole()->status)->toBe('approved');
    $this->postJson(route('clinical.doctor-inpatients.review',[$this->admission,$nurseItem]),['version'=>1,'decision'=>'approve'])->assertOk();
    expect($nurseItem->fresh()->status)->toBe('approved')->and($nurseItem->fresh()->order->reference)->toStartWith('IPD-PRO-');
    // A nurse request naming the second doctor is not this doctor's to review.
    $this->admission->update(['secondary_doctor_id'=>$other->id]);
    $otherItem=$waiting($other,'doctor_visit',$visit->id);
    $panel=$this->actingAs($doctorUser)->getJson(route('clinical.doctor-inpatients.panel',$this->admission))->assertOk();
    expect(collect(collect($panel->json('groups'))->firstWhere('kind','doctor_visit')['items'])->firstWhere('id',$otherItem->id)['review_url'])->toBeNull();
    $this->postJson(route('clinical.doctor-inpatients.review',[$this->admission,$otherItem]),['version'=>1,'decision'=>'approve'])->assertForbidden();
    $this->actingAs($otherUser)->postJson(route('clinical.doctor-inpatients.review',[$this->admission,$otherItem]),['version'=>1,'decision'=>'cancel','reason'=>'Not needed today'])->assertOk();
    expect($otherItem->fresh()->status)->toBe('cancelled')->and(JournalEntry::count())->toBe(0);
});

test('daily activity sheet opens from the nursing dashboard, saves four timed readings per vital per day and refuses invalid or stale saves',function(){
    (require database_path('migrations/2026_12_28_160000_create_nursing_activity_sheet.php'))->up();
    // No menu item of its own: the sheet opens from the Nursing Dashboard, next to the Service Request button.
    (require database_path('migrations/2026_12_28_180000_move_activity_sheet_to_service_requests.php'))->up();
    expect(Submenu::where('route_name','nursing.activity.index')->exists())->toBeFalse();
    $this->get('/nursing/daily-activity-sheet')->assertRedirect('/nursing');
    $this->get(route('nursing.dashboard.index'))->assertOk()->assertSeeInOrder(['data-service-request="'.$this->admission->id.'"','data-activity-sheet="'.$this->admission->id.'"'],false)->assertSee('data-activity-sheet="'.$this->admission->id.'"',false)->assertSee('Graph Between Time And Temperature',false);
    $sheet=$this->getJson(route('nursing.activity.show',$this->admission))->assertOk()->assertJsonPath('date','2026-12-22')->assertJsonPath('can_save',true)
        ->assertJsonPath('min_date','2026-12-21')->assertJsonPath('readings.temperature.0',null)->json();
    $readings=['temperature'=>[['time'=>'06:00','value'=>98.6],['time'=>'10:30','value'=>99.4]],'blood_pressure'=>[['time'=>'06:00','value'=>80,'max'=>120]],'spo2'=>[null,null,['time'=>'08:00','value'=>97]]];
    $saved=$this->postJson(route('nursing.activity.store',$this->admission),['date'=>'2026-12-22','version'=>$sheet['version'],'readings'=>$readings])->assertOk()
        ->assertJsonPath('message','Daily activity sheet saved.')->assertJsonPath('readings.temperature.1',['time'=>'10:30','value'=>99.4,'max'=>null])
        ->assertJsonPath('readings.blood_pressure.0',['time'=>'06:00','value'=>80,'max'=>120])->assertJsonPath('readings.spo2.2.value',97)->json();
    expect(DB::table('nursing_activity_readings')->count())->toBe(4)->and(AccountingAuditLog::where('action','activity_sheet_saved')->count())->toBe(1);
    // A save from an older copy of the sheet is refused.
    $this->postJson(route('nursing.activity.store',$this->admission),['date'=>'2026-12-22','version'=>$sheet['version'],'readings'=>[]])->assertStatus(422)->assertJsonPath('message','This sheet was changed by someone else. Reload the date before saving.');
    $bad=fn(array $r,string $date='2026-12-22')=>$this->postJson(route('nursing.activity.store',$this->admission),['date'=>$date,'version'=>$saved['version'],'readings'=>$r])->assertStatus(422);
    $bad(['blood_pressure'=>[['time'=>'07:00','value'=>130,'max'=>90]]]);
    $bad(['temperature'=>[['value'=>98]]]);
    $bad(['temperature'=>[['time'=>'07:00','value'=>200]]]);
    $bad(['heart_rate'=>[['time'=>'16:00','value'=>80]]]);
    $bad([],'2026-12-23'); $bad([],'2026-12-20');
    expect(DB::table('nursing_activity_readings')->count())->toBe(4);
    // Clearing the day removes its readings; another day stays separate.
    $this->postJson(route('nursing.activity.store',$this->admission),['date'=>'2026-12-22','version'=>$saved['version'],'readings'=>[]])->assertOk();
    $this->getJson(route('nursing.activity.show',$this->admission).'?date=2026-12-21')->assertOk()->assertJsonPath('date_label','Mon 21/12/2026');
    expect(DB::table('nursing_activity_readings')->count())->toBe(0);
    DB::table('nursing_room_access')->where('user_id',$this->nurse->id)->delete();
    $this->getJson(route('nursing.activity.show',$this->admission))->assertForbidden();
});

test('patient charts and service requests menu grants merge into the nursing dashboard grant',function(){
    $menu=Menu::where('name','Nursing')->value('id');
    $chart=Submenu::create(['menu_id'=>$menu,'name'=>'Patient Charts','route_name'=>'nursing.chart.index','is_active'=>true]);
    $requests=Submenu::create(['menu_id'=>$menu,'name'=>'Service Requests','route_name'=>'nursing.requests.index','is_active'=>true]);
    $group=Group::create(['name'=>'Ward Supervisor','is_active'=>true]);
    Permission::create(['group_id'=>$group->id,'submenu_id'=>$chart->id,'can_view'=>true,'can_edit'=>true]);
    Permission::create(['group_id'=>$group->id,'submenu_id'=>$requests->id,'can_view'=>true,'can_create'=>true,'can_approve'=>true]);
    Permission::where('group_id',$this->nurse->group_id)->update(['can_edit'=>false]);
    Permission::create(['group_id'=>$this->nurse->group_id,'submenu_id'=>$chart->id,'can_view'=>true,'can_edit'=>true]);
    (require database_path('migrations/2026_12_28_190000_merge_nursing_pages_into_dashboard.php'))->up();
    expect(Submenu::whereIn('route_name',['nursing.chart.index','nursing.requests.index'])->exists())->toBeFalse();
    $dash=Submenu::where('route_name','nursing.dashboard.index')->value('id');
    expect(Permission::where('group_id',$group->id)->where('submenu_id',$dash)->sole()->only(['can_view','can_create','can_edit','can_approve']))->toEqual(['can_view'=>true,'can_create'=>true,'can_edit'=>true,'can_approve'=>true]);
    expect(Permission::where('group_id',$this->nurse->group_id)->where('submenu_id',$dash)->sole()->can_edit)->toBeTrue();
    $supervisor=User::create(['group_id'=>$group->id,'username'=>'ward-supervisor','password'=>'password','is_active'=>true]);
    expect(app(NursingAccess::class)->can($supervisor,'requests','can_approve'))->toBeTrue()->and(app(NursingAccess::class)->can($supervisor,'chart','can_edit'))->toBeTrue();
});

test('transfer patient window moves the patient now and charges another billing ward only with approval and a reason',function(){
    $this->get(route('nursing.dashboard.index'))->assertOk()->assertDontSee('data-transfer-patient=',false);
    $this->getJson(route('nursing.transfer.panel',$this->admission))->assertForbidden();
    $sub=Submenu::where('route_name','inpatient.current.index')->sole();
    $grant=Permission::create(['group_id'=>$this->nurse->group_id,'submenu_id'=>$sub->id,'can_view'=>true,'can_edit'=>true]);
    $vip=app(RoomManagementService::class)->saveRoom($this->admin,['room_code'=>'NUR-VIP','room_number'=>'9','room_type'=>'vip','maximum_beds'=>1,'billing_basis'=>'per_room','base_rate'=>'80.00','exclusive_occupancy'=>false,'status'=>'active']);
    $this->get(route('nursing.dashboard.index'))->assertOk()->assertSeeInOrder(['>Service Request<','>Patient Chart<','data-transfer-patient="'.$this->admission->id.'"'],false)->assertSee('-Select Ward-');
    $panel=$this->getJson(route('nursing.transfer.panel',$this->admission))->assertOk()->assertJsonPath('can_override',false)->assertJsonPath('reasons.7','Other')
        ->assertJsonPath('admission.bed','Room 1 · Bed 1')->json();
    // Only free beds in the nurse's rooms; the current bed is not offered.
    expect(collect($panel['wards'])->pluck('beds')->flatten(1)->pluck('id')->all())->toBe([$this->emptyBed->id])
        ->and(collect($panel['billing_wards'])->pluck('id')->all())->toContain($vip->id);
    $move=fn(array $extra=[])=>$this->postJson(route('nursing.transfer',$this->admission),array_replace(['request_key'=>(string)Str::uuid(),'room_id'=>$this->room->id,'bed_id'=>$this->emptyBed->id,'transfer_reason'=>'Patient / family request'],$extra));
    $move(['billing_room_id'=>$vip->id,'billing_override_reason'=>'Family pays VIP rate'])->assertForbidden();
    $move()->assertOk()->assertJsonPath('message','Saved successfully.');
    $now=$this->admission->currentBedAssignment()->sole();
    expect($now->bed_id)->toBe($this->emptyBed->id)->and($now->assigned_at->eq(now()))->toBeTrue()->and($now->room_base_rate)->toBe('10.00');
    $grant->update(['can_approve'=>true]);
    $back=['bed_id'=>$this->bed->id,'billing_room_id'=>$vip->id,'transfer_reason'=>'Billing category change'];
    $move($back)->assertStatus(422)->assertJsonPath('message','Enter the reason for using a different billing ward rate.');
    $move($back+['billing_override_reason'=>'Family pays VIP rate'])->assertOk();
    $now=$this->admission->currentBedAssignment()->sole();
    expect($now->bed_id)->toBe($this->bed->id)->and($now->room_base_rate)->toBe('80.00')->and($now->billing_basis)->toBe('per_room')
        ->and($now->accommodation_snapshot['billing_room_code'])->toBe('NUR-VIP')->and($now->transfer_reason)->toContain('Family pays VIP rate');
});

test('change doctor window makes a doctor primary or secondary following the department rules',function(){
    $this->get(route('nursing.dashboard.index'))->assertOk()->assertDontSee('data-change-doctor=',false);
    $this->getJson(route('nursing.doctor.panel',$this->admission))->assertForbidden();
    Permission::create(['group_id'=>$this->nurse->group_id,'submenu_id'=>Submenu::where('route_name','inpatient.current.index')->value('id'),'can_view'=>true,'can_edit'=>true]);
    $surgery=Department::create(['code'=>'SUR','name'=>'Surgery','department_type'=>'clinical','has_admission'=>true,'has_consultation'=>true,'is_active'=>true]);
    $make=fn($no,$dept)=>Doctor::create(['employee_id'=>Employee::create(['employee_no'=>$no,'first_name'=>$no,'last_name'=>'Doctor','sex'=>'male','phone'=>'0','employment_status'=>'active','department_id'=>$dept->id,'job_type_id'=>1,'job_function_id'=>1,'branch_id'=>1,'designation_id'=>1])->id,'consultation_fee'=>0,'is_active'=>true]);
    $colleague=$make('SAME',$this->dept);$surgeon=$make('SURG',$surgery);
    $this->get(route('nursing.dashboard.index'))->assertSee('data-change-doctor="'.$this->admission->id.'"',false)->assertSee('Change Doctor');
    $panel=$this->getJson(route('nursing.doctor.panel',$this->admission))->assertOk()->json();
    expect(collect($panel['doctors'])->pluck('role','id')->all())->toBe([$this->doctor->id=>'primary',$colleague->id=>null,$surgeon->id=>null])
        ->and(collect($panel['doctors'])->firstWhere('id',$surgeon->id)['same_department'])->toBeFalse();
    $change=fn($doctor,$role)=>$this->postJson(route('nursing.doctor.change',$this->admission),['request_key'=>(string)Str::uuid(),'doctor_id'=>$doctor->id,'role'=>$role,'reason'=>'Ward round handover']);
    $change($this->doctor,'secondary')->assertStatus(422);
    $change($surgeon,'secondary')->assertStatus(422);
    $change($colleague,'secondary')->assertOk();
    expect($this->admission->fresh()->only(['attending_doctor_id','secondary_doctor_id']))->toBe(['attending_doctor_id'=>$this->doctor->id,'secondary_doctor_id'=>$colleague->id]);
    // A primary doctor from another department moves the admission there; the old secondary doctor cannot follow.
    $change($surgeon,'primary')->assertOk();
    expect($this->admission->fresh()->only(['department_id','attending_doctor_id','secondary_doctor_id']))->toBe(['department_id'=>$surgery->id,'attending_doctor_id'=>$surgeon->id,'secondary_doctor_id'=>null])
        ->and(DB::table('nursing_doctor_transfers')->count())->toBe(2);
});

test('discharge intimation window records the discharge type and time and can be cancelled',function(){
    $this->get(route('nursing.dashboard.index'))->assertSee('data-discharge="'.$this->admission->id.'"',false)->assertSee('Patient left hospital on his own will');
    $panel=$this->getJson(route('nursing.discharge.panel',$this->admission))->assertOk()->assertJsonPath('stay.active',false)->assertJsonPath('admission.ward','Shared · Room 1 - Bed 1')->json();
    $send=fn(array $data)=>$this->postJson(route('nursing.notice',$this->admission),$data);
    $send(['version'=>0,'discharge_notice'=>true,'expected_discharge_at'=>'2026-12-23 10:00:00','discharge_type'=>'holiday'])->assertStatus(422);
    $send(['version'=>0,'discharge_notice'=>true,'expected_discharge_at'=>'2026-12-23 10:00:00'])->assertStatus(422);
    $send(['version'=>0,'discharge_notice'=>true,'expected_discharge_at'=>'2026-12-23 10:00:00','discharge_type'=>'regular'])->assertOk();
    $stay=DB::table('nursing_stays')->sole();
    expect($stay->discharge_type)->toBe('regular')->and($stay->notice_reason)->toBe('Regular discharge');
    $this->getJson(route('nursing.discharge.panel',$this->admission))->assertJsonPath('stay.active',true)->assertJsonPath('stay.type','regular')->assertJsonPath('stay.at','2026-12-23T10:00')->assertJsonPath('stay.version',1);
    $this->get(route('nursing.dashboard.index'))->assertSee('Discharge intimation');
    $send(['version'=>0,'discharge_notice'=>false,'reason'=>'Stale window'])->assertStatus(422);
    $send(['version'=>1,'discharge_notice'=>false,'reason'=>'Doctor wants one more day'])->assertOk();
    expect(DB::table('nursing_stays')->sole())->discharge_notice->toBeFalsy()->discharge_type->toBeNull();
});

test('discharge summary and general template fill templates with escaped patient data and save sanitized versioned documents',function(){
    $this->admission->update(['admission_reason'=>'Pain <script>alert(1)</script>','intake_details'=>array_replace($this->admission->intake_details ?? [],['diagnoses'=>[['id'=>1,'code'=>'K35','name'=>'Appendicitis']]])]);
    ClinicalOrder::create(['inpatient_admission_id'=>$this->admission->id,'patient_id'=>$this->patient->id,'doctor_id'=>$this->doctor->id,'kind'=>'laboratory','selection_key'=>'cbc','details'=>['text'=>'Complete Blood Count'],'result'=>'Hb 12.5 g/dL','submitted_by'=>$this->admin->id]);
    $this->get(route('nursing.dashboard.index'))->assertSee('data-kind="discharge_summary"',false)->assertSee('data-kind="general"',false)->assertSee('summernote-lite.min.js');
    $panel=$this->getJson(route('nursing.documents.panel',$this->admission).'?kind=discharge_summary')->assertOk()->assertJsonPath('can_save',true)->assertJsonPath('can_template',false)->json();
    $general=$this->getJson(route('nursing.documents.panel',$this->admission).'?kind=general')->assertOk()->json();
    expect(collect($general['templates'])->pluck('name')->all())->toBe(['ECG Template','Wound Care Note']);
    $html=$this->postJson(route('nursing.documents.render',$this->admission),['kind'=>'discharge_summary','template_id'=>$panel['templates'][0]['id']])->assertOk()->json('body');
    expect($html)->toContain('Existing Patient')->toContain('NUR-TEST')->toContain('K35 Appendicitis')->toContain('Complete Blood Count')->toContain('Hb 12.5 g/dL')
        ->toContain('&lt;script&gt;')->not->toContain('<script')->not->toContain('[[');
    $this->postJson(route('nursing.documents.render',$this->admission),['kind'=>'general','template_id'=>$panel['templates'][0]['id']])->assertStatus(422);
    $save=fn(array $data)=>$this->postJson(route('nursing.documents.store',$this->admission),$data+['kind'=>'discharge_summary','template_id'=>$panel['templates'][0]['id']]);
    $first=$save(['body'=>$html.'<p onclick="x()">Advice: rest</p><script>alert(2)</script>'])->assertOk()->json('document');
    expect($first['body'])->toContain('Advice: rest')->not->toContain('onclick')->not->toContain('<script')->and($first['version'])->toBe(1);
    $save(['body'=>'<p>Second new summary</p>'])->assertStatus(422)->assertJsonPath('message','A discharge summary was already saved. Reload it before saving.');
    $save(['id'=>$first['id'],'version'=>1,'body'=>'<p>Updated summary</p>'])->assertOk()->assertJsonPath('document.version',2);
    $save(['id'=>$first['id'],'version'=>1,'body'=>'<p>Stale summary</p>'])->assertStatus(422);
    $save(['id'=>$first['id'],'version'=>2,'body'=>'<p>&nbsp;</p>'])->assertStatus(422);
    foreach(['ECG one','ECG two'] as $text)$this->postJson(route('nursing.documents.store',$this->admission),['kind'=>'general','body'=>"<p>$text</p>"])->assertOk();
    expect(DB::table('nursing_documents')->where('kind','general')->count())->toBe(2);
    $this->getJson(route('nursing.documents.panel',$this->admission).'?kind=general')->assertJsonCount(2,'documents');
    // Only supervisors (Approve on the Nursing Dashboard) add templates.
    $this->postJson(route('nursing.templates.store'),['kind'=>'general','name'=>'Nurse note','body'=>'<p>[[patient_name]]</p>'])->assertForbidden();
    nursingGrant($this->nurse,'chart',['can_approve'=>true]);
    $this->postJson(route('nursing.templates.store'),['kind'=>'general','name'=>'Nurse note','body'=>'<p>[[patient_name]]</p>'])->assertOk();
    $this->postJson(route('nursing.templates.store'),['kind'=>'general','name'=>'Nurse note','body'=>'<p>Again</p>'])->assertStatus(422);
    expect(DB::table('accounting_audit_logs')->where('module','nursing')->whereIn('action',['discharge_summary_saved','general_saved','template_created'])->count())->toBe(5);
});

test('nursing assessment form saves structured answers as a new chart entry each time',function(){
    $this->get(route('nursing.dashboard.index'))->assertSee('data-assessment="'.$this->admission->id.'"',false)->assertSee('Pain Score Chart')->assertSee('Any History Of Previous Hospitalization');
    $this->getJson(route('nursing.assessment.panel',$this->admission))->assertOk()->assertJsonPath('last',null)->assertJsonPath('admission.number',$this->admission->admission_number);
    $form=['request_key'=>(string)Str::uuid(),'assessment_at'=>'2026-12-22 14:30:00','height'=>170,'weight'=>65,'temperature'=>98.6,'systolic'=>120,'diastolic'=>80,'spo2'=>98,
        'periphery'=>'warm','iv_line'=>'satisfactory','allergy'=>'yes','allergy_details'=>'Penicillin','bed_sore'=>'no','bed_sore_details'=>'ignored','pain_score'=>4,'diet_advised'=>'Soft diet'];
    $assess=fn(array $data)=>$this->postJson(route('nursing.assessment.store',$this->admission),$data);
    $assess(array_replace($form,['temperature'=>140]))->assertStatus(422);
    $assess(array_replace($form,['pain_score'=>5]))->assertStatus(422);
    $assess(array_replace($form,['assessment_at'=>'2026-12-22 16:00:00']))->assertStatus(422);
    $assess(['request_key'=>(string)Str::uuid(),'assessment_at'=>'2026-12-22 14:30:00'])->assertStatus(422)->assertJsonPath('message','Fill in the assessment before saving.');
    $assess($form)->assertOk();$assess($form)->assertOk();
    $entry=NursingEntry::where('kind','assessment')->sole();
    expect($entry->content)->toMatchArray(['form'=>'nursing_assessment_v1','allergy'=>'yes','allergy_details'=>'Penicillin','bed_sore'=>'no','pain_score'=>4])->not->toHaveKey('bed_sore_details');
    $assess(array_replace($form,['request_key'=>(string)Str::uuid(),'pain_score'=>8]))->assertOk();
    expect(NursingEntry::where('kind','assessment')->count())->toBe(2);
    $this->getJson(route('nursing.assessment.panel',$this->admission))->assertJsonPath('values.pain_score',8)->assertJsonPath('values.allergy_details','Penicillin');
    $this->get(route('nursing.chart.show',$this->admission))->assertOk()->assertSee('Drug / Food Allergy')->assertSee('Yes — Penicillin')->assertSee('120/80 mm-Hg')->assertSee('8 / 10');
});

test('assigned doctors use the patient chart windows from the doctor dashboard for their own patients only',function(){
    (require database_path('migrations/2026_12_28_160000_create_nursing_activity_sheet.php'))->up();
    $this->mock(\App\Services\DashboardAccessService::class,function($m){ $m->shouldReceive('isActiveUser')->andReturn(true); $m->shouldReceive('canAccess')->andReturn(true); });
    // A doctor group with no Nursing permission and no room access.
    $doctorGroup=Group::create(['name'=>'Doctor Test','is_active'=>true]);
    $doctorUser=User::create(['employee_id'=>$this->doctor->employee_id,'group_id'=>$doctorGroup->id,'username'=>'chart-doctor','password'=>'password','is_active'=>true]);
    $otherEmployee=Employee::create(['employee_no'=>'NUR-DOC4','first_name'=>'Unassigned','last_name'=>'Doctor','sex'=>'male','phone'=>'0','employment_status'=>'active','department_id'=>$this->dept->id,'job_type_id'=>1,'job_function_id'=>1,'branch_id'=>1,'designation_id'=>1]);
    Doctor::create(['employee_id'=>$otherEmployee->id,'consultation_fee'=>0,'is_active'=>true]);
    $otherUser=User::create(['employee_id'=>$otherEmployee->id,'group_id'=>$doctorGroup->id,'username'=>'unassigned-doctor','password'=>'password','is_active'=>true]);
    $this->actingAs($otherUser)->getJson(route('nursing.discharge.panel',$this->admission))->assertForbidden();
    $this->getJson(route('nursing.activity.show',$this->admission))->assertForbidden();
    $this->actingAs($doctorUser);
    // The nurse pages and nurse service routes stay closed; the chart windows of the doctor's own patient open.
    $this->get(route('nursing.dashboard.index'))->assertForbidden();
    $this->getJson(route('nursing.services.panel',$this->admission))->assertForbidden();
    $this->getJson(route('nursing.activity.show',$this->admission))->assertOk()->assertJsonPath('can_save',true);
    $this->getJson(route('nursing.discharge.panel',$this->admission))->assertOk()->assertJsonPath('can_save',true);
    $this->postJson(route('nursing.notice',$this->admission),['version'=>0,'discharge_notice'=>true,'expected_discharge_at'=>'2026-12-23 10:00:00','discharge_type'=>'regular'])->assertOk();
    $this->getJson(route('nursing.documents.panel',$this->admission).'?kind=discharge_summary')->assertOk()->assertJsonPath('can_save',true)->assertJsonPath('can_template',false);
    $this->postJson(route('nursing.documents.store',$this->admission),['kind'=>'discharge_summary','body'=>'<p>Doctor discharge summary</p>'])->assertOk();
    $this->postJson(route('nursing.templates.store'),['kind'=>'general','name'=>'Doctor note','body'=>'<p>x</p>'])->assertForbidden();
    $this->getJson(route('nursing.assessment.panel',$this->admission))->assertOk()->assertJsonPath('can_save',true);
    $this->postJson(route('nursing.assessment.store',$this->admission),['request_key'=>(string)Str::uuid(),'assessment_at'=>'2026-12-22 14:30:00','pain_score'=>2])->assertOk();
    expect(NursingEntry::where('kind','assessment')->sole()->created_by)->toBe($doctorUser->id);
    // Transfers follow the Current Inpatients edit permission; a doctor may choose a free bed in any room.
    $this->getJson(route('nursing.transfer.panel',$this->admission))->assertForbidden();
    $this->getJson(route('nursing.doctor.panel',$this->admission))->assertForbidden();
    Permission::create(['group_id'=>$doctorGroup->id,'submenu_id'=>Submenu::where('route_name','inpatient.current.index')->value('id'),'can_view'=>true,'can_edit'=>true]);
    $ward=app(RoomManagementService::class)->saveRoom($this->admin,['room_code'=>'NUR-R2','room_number'=>'2','room_type'=>'shared','maximum_beds'=>1,'billing_basis'=>'per_bed','base_rate'=>'10.00','exclusive_occupancy'=>false,'status'=>'active']);
    $free=app(RoomManagementService::class)->saveBed($this->admin,$ward,['bed_code'=>'NUR-R2-B1','bed_number'=>'1','status'=>'available']);
    $panel=$this->getJson(route('nursing.transfer.panel',$this->admission))->assertOk()->json();
    expect(collect($panel['wards'])->pluck('beds')->flatten(1)->pluck('id')->sort()->values()->all())->toBe([$this->emptyBed->id,$free->id]);
    $this->postJson(route('nursing.transfer',$this->admission),['request_key'=>(string)Str::uuid(),'room_id'=>$ward->id,'bed_id'=>$free->id,'transfer_reason'=>'Patient / family request'])->assertOk();
    expect($this->admission->currentBedAssignment()->sole()->bed_id)->toBe($free->id);
    $this->getJson(route('nursing.doctor.panel',$this->admission))->assertOk();
});

test('the super administrator is granted every page and views the doctor dashboard as a chosen doctor',function(){
    $permissions=app(\App\Services\PermissionService::class);
    Permission::where('group_id',$this->admin->group_id)->delete();
    expect($permissions->can($this->admin,'nursing.access.index'))->toBeFalse();
    (require database_path('migrations/2026_12_29_120000_grant_super_administrator_everything.php'))->up();
    (require database_path('migrations/2026_12_29_120000_grant_super_administrator_everything.php'))->up();
    expect(Permission::where('group_id',$this->admin->group_id)->count())->toBe(Submenu::count())
        ->and($permissions->can($this->admin,'nursing.access.index','can_reverse'))->toBeTrue()
        ->and($permissions->can($this->nurse,'nursing.access.index'))->toBeFalse();
    $this->actingAs($this->admin)->get(route('nursing.dashboard.index'))->assertOk()->assertSee('data-transfer-patient="'.$this->admission->id.'"',false);
    // Admin has no doctor profile: the Doctor Dashboard windows work as the chosen doctor.
    $this->mock(\App\Services\DashboardAccessService::class,function($m){ $m->shouldReceive('isActiveUser')->andReturn(true); $m->shouldReceive('canAccess')->andReturn(true); });
    $this->getJson(route('clinical.doctor-inpatients.panel',$this->admission))->assertOk();
    expect(session(\App\Services\Clinical\DoctorInpatientAccess::ADMIN_VIEW_KEY))->toBe($this->doctor->id);
});
