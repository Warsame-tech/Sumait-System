<?php

use App\Models\{ClinicalNote, ClinicalOrder, Consultation, Dashboard, Department, Doctor, Employee, Group, Menu, Patient, Permission, Submenu, User};
use App\Services\Clinical\{ClinicalCatalog, ClinicalWorkspace};
use Database\Seeders\ClinicalWorkspaceMenuSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','app.timezone'=>'Africa/Nairobi']);
    DB::purge('sqlite');
    DB::connection()->getPdo()->sqliteCreateFunction('CONCAT_WS',fn($separator,...$parts)=>implode($separator,array_filter($parts,fn($v)=>$v!==null)));
    DB::connection()->getPdo()->sqliteCreateFunction('CONCAT',fn(...$parts)=>implode('',$parts));
    DB::connection()->getPdo()->sqliteCreateFunction('LPAD',fn($value,$length,$padding)=>str_pad((string)$value,$length,$padding,STR_PAD_LEFT));
    foreach(glob(database_path('migrations/2026_10_2[123]_*.php')) as $path)(require $path)->up();
    (require database_path('migrations/2026_11_05_100000_add_auto_open_to_menus.php'))->up();
    foreach(['2026_10_24_080000_create_diagnostic_masters.php','2026_10_24_100000_create_pathology_masters.php','2026_10_25_120000_create_shared_item_master.php','2026_10_26_180000_create_stores_master.php','2026_10_26_220000_create_inventory_ledger.php','2026_11_04_140000_create_clinical_workspace.php'] as $file)(require database_path('migrations/'.$file))->up();
    (require database_path('migrations/2026_11_06_120000_create_opd_bills.php'))->up();
    (require database_path('migrations/2026_11_06_130000_add_discount_to_opd_bill_lines.php'))->up();
    (require database_path('migrations/2026_11_06_160000_extend_clinical_masters.php'))->up();
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-04 10:00:00','Africa/Nairobi'));
    $group=Group::create(['name'=>'Doctor','is_active'=>true]);
    $this->seed(ClinicalWorkspaceMenuSeeder::class);
    $this->seed(\Database\Seeders\DoctorVisitsMenuSeeder::class);
    Permission::where('group_id', $group->id)
        ->whereHas('submenu', fn ($q) => $q->where('route_name', 'like', 'doctor.visits.%'))
        ->update(['can_create' => true, 'can_edit' => true]);
    $dept=Department::create(['name'=>'Outpatient','code'=>'OPD','department_type'=>'clinical','has_consultation'=>true,'has_admission'=>true,'is_active'=>true]);
    foreach(['job_types','job_functions','branches','designations'] as $t)DB::table($t)->insert($t==='job_types'?['name'=>'Doctor']:['name'=>'Doctor','code'=>'DOC']);
    $this->doctors=collect();
    foreach(['Amina','Other'] as $i=>$name){$e=Employee::create(['employee_no'=>'DOC-'.$i,'first_name'=>$name,'last_name'=>'Doctor','sex'=>'female','phone'=>'123','employment_status'=>'active','department_id'=>$dept->id,'job_type_id'=>1,'job_function_id'=>1,'branch_id'=>1,'designation_id'=>1]);$this->doctors->push(Doctor::create(['employee_id'=>$e->id,'consultation_fee'=>'8','is_active'=>true]));}
    $this->doctor=$this->doctors->first();
    $this->user=User::create(['employee_id'=>$this->doctor->employee_id,'username'=>'clinical-doctor','password'=>'password','group_id'=>$group->id,'is_active'=>true,'must_change_password'=>false]);
    $dashboard=Dashboard::create(['name'=>'Doctor Dashboard','code'=>'doctor','route_name'=>'dashboards.doctor','is_active'=>true]);$this->user->dashboards()->attach($dashboard->id,['is_default'=>true]);
    $this->patient=Patient::create(['uhid'=>'TEST-CLINICAL','first_name'=>'Clinical','last_name'=>'Patient','date_of_birth'=>'1990-01-01','gender'=>'female','mobile_number'=>'123','is_active'=>true]);
    $this->visit=Consultation::create(['consultation_no'=>'CON-TEST-1','patient_id'=>$this->patient->id,'doctor_id'=>$this->doctor->id,'consultation_date'=>now(),'visit_type'=>'first_visit','consultation_fee'=>'8','discount_amount'=>'0','status'=>'waiting','registered_by'=>$this->user->id]);
    $this->payload=['version'=>0,'document'=>array_fill_keys(ClinicalWorkspace::KINDS,[])];
    $this->diagnosis = \App\Models\ClinicalTerm::create(['kind'=>'diagnosis','name'=>'Clinician-entered diagnosis','name_key'=>'clinician-entered diagnosis','code'=>'TEST-D','created_by'=>$this->user->id,'is_active'=>true]);
    $this->symptom = \App\Models\ClinicalTerm::create(['kind'=>'symptom','name'=>'Recorded symptom','name_key'=>'recorded symptom','created_by'=>$this->user->id,'is_active'=>true]);
    $this->payload['document']['assessment']='Recorded clinical assessment';$this->payload['document']['diagnosis']=[['id'=>$this->diagnosis->id]];
    $this->actingAs($this->user);
});

function clinicalUrl($test,string $action): string {return route('clinical.doctor-consultations.'.$action,$test->visit);}

test('new service submissions during an active stay link to that admission while old outpatient orders remain unchanged', function () {
    foreach (['2026_12_08_180000_create_inpatient_foundation.php','2026_12_21_130000_add_secondary_doctor_to_inpatient_admissions.php','2026_12_21_140000_allow_direct_inpatient_admission.php','2026_12_22_140000_link_service_orders_to_admissions.php'] as $file) (require database_path('migrations/'.$file))->up();
    $this->payload['document']['procedure']=[['text'=>'Outpatient procedure']];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    $submit=route('clinical.doctor-consultations.submit',[$this->visit,'procedure']);
    $this->postJson($submit,['version'=>1])->assertOk();
    $old=ClinicalOrder::sole();$original=$old->getRawOriginal();
    $admission=\App\Models\InpatientAdmission::create(['request_key'=>(string)\Illuminate\Support\Str::uuid(),'admission_number'=>'ADM-CONTEXT','patient_id'=>$this->patient->id,'active_patient_id'=>$this->patient->id,
        'department_id'=>$this->doctor->employee->department_id,'attending_doctor_id'=>$this->doctor->id,'admission_date'=>now(),'admission_type'=>'direct','admission_reason'=>'Test stay','priority'=>'routine','status'=>'active','admitted_by'=>$this->user->id,'created_by'=>$this->user->id,'updated_by'=>$this->user->id]);
    $this->payload['version']=2;$this->payload['document']['procedure'][]=['text'=>'Inpatient procedure'];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    $this->postJson($submit,['version'=>3,'inpatient_admission_id'=>999999])->assertOk()->assertJsonCount(2,'references');
    $new=ClinicalOrder::where('inpatient_admission_id',$admission->id)->get();
    expect($new)->toHaveCount(2)->and($old->fresh()->getRawOriginal())->toBe($original);
    $this->postJson($submit,['version'=>4])->assertOk()->assertJsonCount(0,'references');
    expect(ClinicalOrder::count())->toBe(3)->and($new->first()->encounter_key)->toBe('admission:'.$admission->id);
});

test('patient outstanding report reconstructs posted patient debt aging reversals and exports without changing financial data', function () {
    $this->seed(\Database\Seeders\PatientOutstandingMenuSeeder::class);
    $url=route('reports.patient-outstanding.index');
    $this->get($url)->assertForbidden();
    $submenu=Submenu::where('route_name','reports.patient-outstanding.index')->firstOrFail();
    Permission::create(['group_id'=>$this->user->group_id,'submenu_id'=>$submenu->id,'can_view'=>true]);
    // The test doctor sees only the employee's branch.
    $type=\App\Models\AccountType::create(['code'=>'DEBT','name'=>'Debtor accounts','category'=>'asset','normal_balance'=>'debit']);
    $ar=\App\Models\Account::create(['account_code'=>'DEBT-AR','account_name'=>'Patient AR','account_type_id'=>$type->id,'normal_balance'=>'debit','is_postable'=>true,'is_active'=>true]);
    $other=\App\Models\Account::create(['account_code'=>'DEBT-OTHER','account_name'=>'Other','account_type_id'=>$type->id,'normal_balance'=>'credit','is_postable'=>true,'is_active'=>true]);
    \App\Models\AccountingSetting::create(['setting_group'=>'billing','setting_key'=>'receivable_account','service_area'=>'general','account_id'=>$ar->id,'is_default'=>true,'is_active'=>true]);
    $currency=\App\Models\Currency::create(['code'=>'USD','name'=>'US Dollar','is_active'=>true]);
    $year=\App\Models\FiscalYear::create(['code'=>'FY-D','name'=>'2026','start_date'=>'2026-01-01','end_date'=>'2026-12-31','status'=>'open','is_current'=>true]);
    $period=\App\Models\AccountingPeriod::create(['fiscal_year_id'=>$year->id,'period_number'=>1,'code'=>'D1','name'=>'2026','start_date'=>'2026-01-01','end_date'=>'2026-12-31','status'=>'open']);
    $journal=function($source,$id,$date,$debit,$credit,$reference,$reversal=null,$status='posted')use($currency,$year,$period,$ar,$other){
        $entry=\App\Models\JournalEntry::create(['journal_number'=>'D-'.(\App\Models\JournalEntry::count()+1),'entry_date'=>$date,
            'fiscal_year_id'=>$year->id,'accounting_period_id'=>$period->id,'currency_id'=>$currency->id,'source_type'=>$source,
            'source_id'=>$id,'reference'=>$reference,'description'=>'Isolated debtor test','status'=>$status,
            'total_debit'=>max($debit,$credit),'total_credit'=>max($debit,$credit),'reversal_of_id'=>$reversal]);
        $entry->lines()->createMany([
            ['line_number'=>1,'account_id'=>$ar->id,'debit'=>$debit,'credit'=>$credit],
            ['line_number'=>2,'account_id'=>$other->id,'debit'=>$credit,'credit'=>$debit],
        ]);
        return $entry;
    };
    $this->visit->update(['consultation_fee'=>'20.00','consultation_date'=>'2026-10-01 12:00:00']);
    $charge=$journal('consultation',(string)$this->visit->id,'2026-10-01','20.00','0.00',$this->visit->consultation_no);
    $payment=$journal('consultation_receipt',(string)$this->visit->id,'2026-10-02','0.00','5.00',$this->visit->consultation_no);
    $before=\App\Models\JournalEntry::count();
    $this->get($url)->assertOk()->assertSee('Patient Outstanding Payments')->assertSee('Age Since Charge');
    $response=$this->getJson($url.'?mode=asof&cutoff=2026-10-03&length=10&draw=1')->assertOk()
        ->assertJsonPath('summary.outstanding','15.00')->assertJsonPath('summary.patients',1)->assertJsonPath('summary.partial',1);
    $this->getJson($url.'/'.$this->patient->id.'?mode=asof&cutoff=2026-10-03')->assertOk()->assertJsonPath('data.0.balance','15.00');
    $this->getJson($url.'/999999')->assertNotFound();
    $this->getJson($url.'?mode=asof&cutoff=2026-10-01')->assertOk()->assertJsonPath('summary.outstanding','20.00');
    $this->getJson($url.'?search[value]=TEST-CLINICAL')->assertOk()->assertJsonPath('recordsFiltered',1);
    $this->getJson($url.'?search[value]=unknown')->assertOk()->assertJsonPath('recordsFiltered',0)->assertJsonPath('summary.outstanding','0.00');
    $this->getJson($url.'?date_from=2026-10-02')->assertOk()->assertJsonPath('recordsFiltered',0);
    $this->getJson($url.'?aging=31-60')->assertOk()->assertJsonPath('summary.outstanding','15.00');
    expect(\App\Models\JournalEntry::count())->toBe($before);
    $journal('manual',null,'2026-10-04','5.00','0.00',$payment->journal_number,$payment->id);
    $this->getJson($url.'?mode=asof&cutoff=2026-10-05')->assertOk()->assertJsonPath('summary.outstanding','20.00');
    $journal('manual',null,'2026-10-06','0.00','20.00',$charge->journal_number,$charge->id);
    $this->getJson($url)->assertOk()->assertJsonPath('recordsFiltered',0);
    $this->getJson($url.'?mode=asof&cutoff=2026-10-03&export=data')->assertOk()->assertJsonPath('recordsFiltered',1)->assertJsonCount(1,'data');
    $excel=$this->get($url.'?mode=asof&cutoff=2026-10-03&export=excel')->assertOk();
    expect(substr($excel->getContent(),0,2))->toBe('PK');
    $this->groupForDebt=Group::create(['name'=>'Super Administrator','is_active'=>true]);
    $this->user->update(['group_id'=>$this->groupForDebt->id]);
    $this->user->unsetRelation('group');
    $this->seed(\Database\Seeders\PatientOutstandingMenuSeeder::class);
    $this->getJson($url.'?mode=asof&cutoff=2026-10-03')->assertOk()
        ->assertJsonPath('reconciliation.0.subledger_total','15.00')->assertJsonPath('reconciliation.0.gl_total','15.00')
        ->assertJsonPath('reconciliation.0.status','Reconciled');
    foreach (['laboratory','radiology'] as $kind) {
        $bill=DB::table('opd_bills')->insertGetId(['request_key'=>(string)\Illuminate\Support\Str::uuid(),'patient_id'=>$this->patient->id,
            'doctor_id'=>$this->doctor->id,'created_by'=>$this->user->id,'service_area'=>$kind,'bill_date'=>'2026-10-10',
            'gross_amount'=>30,'discount_amount'=>5,'paid_amount'=>5]);
        $reference='OPD-'.str_pad($bill,8,'0',STR_PAD_LEFT);
        $journal('opd_'.$kind.'_charge',(string)$bill,'2026-10-10','25.00','0.00',$reference);
        $journal('opd_'.$kind.'_receipt',(string)$bill,'2026-10-10','0.00','5.00',$reference);
        $journal('opd_'.$kind.'_collection',$bill.':later','2026-10-11','0.00','3.00',$reference);
    }
    $this->getJson($url.'?mode=asof&cutoff=2026-10-11')->assertOk()->assertJsonPath('recordsFiltered',1)
        ->assertJsonPath('summary.outstanding','34.00')->assertJsonPath('summary.totals.adjustments','10.00')
        ->assertJsonPath('summary.totals.paid','16.00')->assertJsonPath('reconciliation.0.status','Reconciled');
    $this->getJson($url.'?service=laboratory')->assertOk()->assertJsonPath('summary.outstanding','17.00');
    Permission::where('group_id',$this->user->group_id)->where('submenu_id',$submenu->id)->update(['can_view'=>false]);
    $this->getJson($url)->assertForbidden();
    $this->getJson($url.'/'.$this->patient->id)->assertForbidden();
    $this->get($url.'?export=excel')->assertForbidden();
});

test('inpatient service masters keep a list price and require one except for bed procedures', function () {
    (require database_path('migrations/2026_12_28_100000_add_ipd_service_masters.php'))->up();
    $this->seed(\Database\Seeders\ClinicalMastersMenuSeeder::class);
    foreach (Submenu::where('route_name','like','clinical.masters.%')->get() as $masterMenu) {
        Permission::firstOrCreate(['group_id'=>$this->user->group_id,'submenu_id'=>$masterMenu->id],['can_view'=>true,'can_create'=>true,'can_edit'=>true,'can_delete'=>true]);
    }
    $url = route('management.clinical-masters.index');
    $this->get(route('clinical.masters.ot_procedure'))->assertOk()->assertSee('OT Procedure Master')->assertSee('Doctor Visit Master')->assertSee('Price (USD)');
    $this->postJson($url,['kind'=>'ot_procedure','name'=>'Appendectomy','is_active'=>true])->assertUnprocessable()->assertJsonValidationErrors('price');
    $saved = $this->postJson($url,['kind'=>'ot_procedure','name'=>'Appendectomy','code'=>'OT-1','price'=>'350.00','category'=>'General Surgery','is_active'=>true])->assertCreated()->json('data');
    expect((float)$saved['price'])->toBe(350.0)->and($saved['code'])->toBe('OT-1')->and($saved['category'])->toBe('General Surgery');
    $this->postJson($url,['kind'=>'procedure','name'=>'Wound dressing','is_active'=>true])->assertCreated();
    $this->getJson($url.'?'.http_build_query(['kind'=>'ot_procedure','draw'=>1,'start'=>0,'length'=>10,'order'=>[['column'=>3,'dir'=>'desc']]]))->assertOk()->assertJsonPath('recordsTotal',1);
    $symptom = $this->postJson($url,['kind'=>'symptom','name'=>'Priced symptom','price'=>'5','is_active'=>true])->assertCreated()->json('data');
    expect(\App\Models\ClinicalTerm::find($symptom['id'])->price)->toBeNull();
});

test('clinical masters CRUD permissions normalization code versions and paginated search use the central catalog', function () {
    $this->seed(\Database\Seeders\ClinicalMastersMenuSeeder::class);
    $url = route('management.clinical-masters.index');
    $this->get($url)->assertForbidden();
    $submenu = Submenu::where('route_name','clinical.masters.symptom')->firstOrFail();
    foreach (Submenu::where('route_name','like','clinical.masters.%')->get() as $masterMenu) {
        Permission::create(['group_id'=>$this->user->group_id,'submenu_id'=>$masterMenu->id,'can_view'=>true,'can_create'=>true,'can_edit'=>true,'can_delete'=>true]);
    }
    $this->get($url)->assertRedirect(route('clinical.masters.symptom'));
    $this->get(route('clinical.masters.symptom'))->assertOk()->assertSee('Physical Examination Master')->assertSee('Diagnosis Master');
    foreach(array_keys(\App\Models\ClinicalTerm::KINDS) as $kind) {
        $this->getJson($url.'?'.http_build_query([
            'kind'=>$kind,'draw'=>1,'start'=>0,'length'=>10,'status'=>'',
            'search'=>['value'=>'','regex'=>'false'],'order'=>[['column'=>4,'dir'=>'asc']],
        ]))->assertOk()->assertJsonStructure(['draw','recordsTotal','recordsFiltered','data'])->assertJsonPath('draw',1);
    }
    foreach (['symptom','physical_examination','diagnosis'] as $kind) {
        $payload = ['kind'=>$kind,'name'=>'  Abdominal   Test  ','sort_order'=>12,'is_active'=>true,'category'=>'Abdominal',
            'code'=>$kind==='diagnosis'?'TEST-CODE':null,'classification'=>'Local','version'=>'1'];
        $record = $this->postJson($url,$payload)->assertCreated()->json('data');
        $this->postJson($url,$payload)->assertUnprocessable();
        $this->putJson($url.'/'.$record['id'],[...$payload,'name'=>'Updated test'])->assertOk();
        $this->getJson($url.'?kind='.$kind.'&search[value]=updated&length=10&draw=1')->assertOk()->assertJsonPath('recordsFiltered',1);
        $this->getJson(clinicalUrl($this,'catalog').'?kind='.$kind.'&q=updated')->assertOk()->assertJsonPath('results.0.id',$record['id']);
        $this->patchJson($url.'/'.$record['id'].'/status',['is_active'=>false])->assertOk();
        $this->getJson(clinicalUrl($this,'catalog').'?kind='.$kind.'&q=updated')->assertOk()->assertJsonCount(0,'results');
        if ($kind==='diagnosis') {
            $this->postJson($url,[...$payload,'code'=>'test-code','name'=>'Different'])->assertUnprocessable();
            $this->postJson($url,[...$payload,'version'=>'2'])->assertCreated();
        }
    }
    $this->postJson($url,['kind'=>'diagnosis','name'=>'Missing code','is_active'=>true])->assertUnprocessable();
    $this->postJson($url,['kind'=>'symptom','name'=>'RECORDED   SYMPTOM','is_active'=>true])->assertUnprocessable();
    for($index=0;$index<32;$index++) \App\Models\ClinicalTerm::create(['kind'=>'symptom','name'=>'Paged '.$index,'name_key'=>'paged '.$index,'created_by'=>$this->user->id,'is_active'=>true]);
    $this->getJson(clinicalUrl($this,'catalog').'?kind=symptom&q=paged&page=1')->assertOk()->assertJsonCount(30,'results')->assertJsonPath('pagination.more',true);
    $this->getJson(clinicalUrl($this,'catalog').'?kind=symptom&q=paged&page=2')->assertOk()->assertJsonCount(2,'results')->assertJsonPath('pagination.more',false);
    Permission::where('submenu_id',$submenu->id)->update(['can_create'=>false,'can_edit'=>false,'can_delete'=>false]);
    $this->postJson($url,['kind'=>'symptom','name'=>'Forbidden','is_active'=>true])->assertForbidden();
    $this->putJson($url.'/'.$this->symptom->id,['kind'=>'symptom'])->assertForbidden();
    $this->patchJson($url.'/'.$this->symptom->id.'/status',['is_active'=>false])->assertForbidden();
    Permission::where('submenu_id',$submenu->id)->update(['can_edit'=>true]);
    $this->putJson($url.'/'.$this->symptom->id,['kind'=>'symptom','name'=>'Recorded symptom','is_active'=>false])->assertForbidden();
    Permission::where('submenu_id',$submenu->id)->update(['can_view'=>false]);
    $this->get(route('clinical.masters.symptom'))->assertForbidden();
    $this->getJson($url.'?kind=symptom')->assertForbidden();
    $this->get(route('clinical.masters.diagnosis'))->assertOk()->assertDontSee('Symptom Master');
    $this->getJson(clinicalUrl($this,'catalog').'?kind=symptom&q=recorded')->assertOk();
});

test('shared master selections persist findings and retain snapshots through deactivation and 24 hour amendments', function () {
    $exam = \App\Models\ClinicalTerm::create(['kind'=>'physical_examination','name'=>'Abdominal examination','name_key'=>'abdominal examination',
        'category'=>'Abdominal','created_by'=>$this->user->id,'is_active'=>true]);
    $this->payload['document']['symptom']=[['id'=>$this->symptom->id,'severity'=>'mild']];
    $this->payload['document']['physical_examination']=[['id'=>$exam->id,'finding'=>'Recorded finding','notes'=>'Doctor notes'],['id'=>$exam->id]];
    $this->payload['document']['diagnosis']=[['id'=>$this->diagnosis->id,'primary'=>true]];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    expect(DB::table('clinical_selections')->where('consultation_id',$this->visit->id)->count())->toBe(3);
    expect(DB::table('clinical_selections')->where('clinical_term_id',$exam->id)->value('finding'))->toBe('Recorded finding');
    $this->get(clinicalUrl($this,'show'))->assertOk()->assertSee('Recorded finding')->assertSee('Physical Examination');
    $this->diagnosis->update(['name'=>'Changed master name','code'=>'CHANGED','is_active'=>false]);
    $exam->update(['is_active'=>false]);
    $this->payload['version']=1;
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertOk()->assertJsonPath('document.diagnosis.0.text','Clinician-entered diagnosis')
        ->assertJsonPath('document.diagnosis.0.code','TEST-D');
    $this->payload['version']=2;$this->payload['document']['physical_examination'][0]['finding']='Amended finding';
    $this->travel(23)->hours();
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk()->assertJsonPath('document.physical_examination.0.finding','Amended finding');
    $this->payload['version']=3;$this->payload['document']['physical_examination']=[];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    expect(DB::table('clinical_selections')->where('clinical_term_id',$exam->id)->exists())->toBeFalse();
    $this->travel(1)->hours();$this->payload['version']=4;
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertForbidden();
    expect(DB::table('journal_entries')->count())->toBe(0);
    expect(DB::table('inventory_movements')->count())->toBe(0);
});

test('free clinical notes cannot create masters or select inactive or wrong-kind definitions', function () {
    $count=\App\Models\ClinicalTerm::count();
    $this->payload['document']['symptom']=[['text'=>'Uncontrolled symptom']];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertUnprocessable();
    expect(\App\Models\ClinicalTerm::count())->toBe($count);
    $this->payload['document']['symptom']=[['id'=>$this->diagnosis->id]];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertUnprocessable();
    $this->symptom->update(['is_active'=>false]);
    $this->payload['document']['symptom']=[['id'=>$this->symptom->id]];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertUnprocessable();
});

test('workspace renders and draft is versioned without financial or stock changes',function(){
    $this->get(clinicalUrl($this,'show'))->assertOk()->assertSee('Clinical Patient')->assertSee('Doctor Consultation')->assertSee('cwPrint')
        ->assertSee('jquery-3.7.1.min.js')->assertSee('select2.min.js')->assertSee('select2.min.css')->assertSee('cw-clinical-grid');
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk()->assertJsonPath('version',1);
    expect($this->visit->fresh()->status)->toBe('in_progress');expect(ClinicalNote::count())->toBe(1);
    expect(ClinicalNote::first()->document['vitals_recorded_by'] ?? null)->toBeNull();
    expect(DB::table('journal_entries')->count())->toBe(0);expect(DB::table('inventory_movements')->count())->toBe(0);expect(ClinicalOrder::count())->toBe(0);
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertStatus(409);
    expect(DB::table('clinical_revisions')->count())->toBe(1);
});

test('doctor visit categories are dynamic submenus with scoped dashboard views and preserved custom permissions',function(){
    $this->seed(\Database\Seeders\DoctorVisitsMenuSeeder::class);
    foreach(['total'=>'Visit Total','pending'=>'Visit Pending','finalized'=>'Visit Finalized','in_progress'=>'Doctor Visit'] as $category=>$label){
        $submenu=Submenu::where('route_name','doctor.visits.'.$category)->firstOrFail();
        expect($submenu->menu->name)->toBe('Doctor');
        // The Doctor menu opens and closes like the other menus (no longer always expanded).
        expect($submenu->menu->is_auto_open)->toBeFalse();
        $this->get(route('doctor.visits.'.$category,['date'=>'2026-11-04']))->assertOk()->assertViewHas('selectedCategory',$category)->assertSee($label)->assertDontSee('data-category=',false);
    }
    $permission=Permission::whereHas('submenu',fn($q)=>$q->where('route_name','doctor.visits.pending'))->firstOrFail();
    expect(Menu::where('name','!=','Doctor')->where('is_auto_open',true)->count())->toBe(0);
    $permission->update(['can_view'=>false]);$this->seed(\Database\Seeders\DoctorVisitsMenuSeeder::class);
    expect($permission->fresh()->can_view)->toBeFalse();
    $this->get(route('doctor.visits.pending'))->assertForbidden();
    $this->user->dashboards()->detach();$this->get(route('doctor.visits.total'))->assertForbidden();
});
test('doctor visit menu view access opens assigned consultations without granting write access', function () {
    $this->seed(\Database\Seeders\DoctorVisitsMenuSeeder::class);
    Permission::where('group_id', $this->user->group_id)
        ->whereHas('submenu', fn ($q) => $q->where('route_name', 'like', 'doctor.visits.%'))
        ->update(['can_edit' => false]);

    $this->get(route('doctor.visits.total'))->assertOk();
    $this->get(clinicalUrl($this, 'show'))->assertOk()->assertViewHas('editable', false);
    $this->postJson(clinicalUrl($this, 'draft'), $this->payload)->assertForbidden();

    $this->visit->update(['doctor_id' => $this->doctors->last()->id]);
    $this->get(clinicalUrl($this, 'show'))->assertForbidden();

    $this->visit->update(['doctor_id' => $this->doctor->id]);
    $this->user->dashboards()->detach();
    $this->get(clinicalUrl($this, 'show'))->assertForbidden();
});

test('ownership and same patient history are enforced on all entry points',function(){
    $this->visit->update(['doctor_id'=>$this->doctors->last()->id]);
    $this->getJson(clinicalUrl($this,'show'))->assertForbidden();$this->getJson(clinicalUrl($this,'catalog').'?kind=laboratory')->assertForbidden();$this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertForbidden();
    $this->visit->update(['doctor_id'=>$this->doctor->id]);
    $other=Patient::create(['uhid'=>'OTHER','first_name'=>'Other','gender'=>'male','mobile_number'=>'123','is_active'=>true]);
    $foreign=Consultation::create([...$this->visit->getAttributes(),'id'=>null,'consultation_no'=>'CON-OTHER','patient_id'=>$other->id]);
    $this->getJson(clinicalUrl($this,'show').'?history='.$foreign->id)->assertNotFound();
});
test('finalization preserves timestamp and original snapshot and enforces 24 hour amendment',function(){
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertOk();$note=ClinicalNote::first();$final=$note->finalized_at->toDateTimeString();
    expect($this->visit->fresh()->status)->toBe('completed');expect(ClinicalOrder::count())->toBe(0);
    $this->payload['version']=1;$this->payload['document']['assessment']='Amended assessment';
    $this->travel(23)->hours();
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    expect($note->fresh()->finalized_at->toDateTimeString())->toBe($final);
    expect(json_decode(DB::table('clinical_revisions')->where('action','finalize')->value('after_document'),true)['assessment'])->toBe('Recorded clinical assessment');
    $this->travel(2)->hours();$this->payload['version']=2;$this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertForbidden();
    $this->postJson(clinicalUrl($this,'correction'),['reason'=>'Correction','text'=>'Additional record'])->assertForbidden();
    Permission::where('group_id',$this->user->group_id)->update(['can_reverse'=>true]);
    $this->postJson(clinicalUrl($this,'correction'),['reason'=>'Correction','text'=>'Additional record'])->assertOk();
    expect($note->fresh()->document['assessment'])->toBe('Amended assessment');expect(DB::table('clinical_revisions')->where('action','correction')->count())->toBe(1);
});
test('historical view uses actual saved visit and is read only',function(){
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    $old=Consultation::create(['consultation_no'=>'OLD-VISIT','patient_id'=>$this->patient->id,'doctor_id'=>$this->doctors->last()->id,'consultation_date'=>now()->subDays(5),'visit_type'=>'first_visit','consultation_fee'=>0,'discount_amount'=>0,'status'=>'completed','registered_by'=>$this->user->id]);
    ClinicalNote::create(['consultation_id'=>$old->id,'document'=>['assessment'=>'Historical saved assessment'],'version'=>1,'updated_by'=>$this->user->id,'finalized_at'=>now()->subDays(5),'finalized_by'=>$this->user->id]);
    $this->get(clinicalUrl($this,'show').'?history='.$old->id)->assertOk()->assertSee('Historical saved assessment')->assertSee('Historical record')->assertDontSee('id="cwSave"',false);
});
test('procedure submission is explicit idempotent and preserves immutable submitted selections',function(){
    $this->payload['document']['procedure']=[['text'=>'Clinician requested procedure']];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    expect(ClinicalOrder::count())->toBe(0);
    $url=route('clinical.doctor-consultations.submit',[$this->visit,'procedure']);
    $this->postJson($url,['version'=>1])->assertOk()->assertJsonCount(1,'references');
    $this->postJson($url,['version'=>2])->assertOk()->assertJsonCount(0,'references');
    expect(ClinicalOrder::count())->toBe(1);expect(ClinicalOrder::first()->status)->toBe('pending');
    $this->payload['version']=2;$this->payload['document']['procedure']=[];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();expect(count(ClinicalNote::first()->document['procedure']))->toBe(1);
    expect(DB::table('journal_entries')->count())->toBe(0);expect(DB::table('inventory_movements')->count())->toBe(0);
});
test('service queue permissions and result lifecycle are independent of doctor finalization',function(){
    $this->payload['document']['procedure']=[['text'=>'Actual procedure request']];$this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    $this->postJson(route('clinical.doctor-consultations.submit',[$this->visit,'procedure']),['version'=>1])->assertOk();$order=ClinicalOrder::first();
    $queue=route('clinical.orders.procedure');$this->getJson($queue)->assertForbidden();
    $sub=Submenu::where('route_name','clinical.orders.procedure')->first();Permission::create(['group_id'=>$this->user->group_id,'submenu_id'=>$sub->id,'can_view'=>true,'can_edit'=>true]);
    $this->get($queue)->assertOk()->assertSee('jquery.dataTables.min.js')->assertSee('jquery-3.7.1.min.js');$this->getJson($queue.'?draw=1&start=0&length=10',['X-Requested-With'=>'XMLHttpRequest'])->assertOk()->assertJsonPath('recordsTotal',1);
    $update=route('clinical.orders.procedure.update',$order);
    $this->putJson($update,['version'=>1,'status'=>'completed'])->assertUnprocessable();
    $this->putJson($update,['version'=>1,'status'=>'completed','result'=>'Actual completion note'])->assertOk();
    $this->putJson($update,['version'=>2,'status'=>'completed','result'=>'Overwrite'])->assertUnprocessable();
    expect($order->fresh()->result)->toBe('Actual completion note');
});
test('validation blocks invalid vitals and multiple primary diagnoses',function(){
    $this->payload['document']['spo2']=101;$this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertUnprocessable();
    $otherDiagnosis = \App\Models\ClinicalTerm::create(['kind'=>'diagnosis','name'=>'Other diagnosis','name_key'=>'other diagnosis','code'=>'TEST-2','created_by'=>$this->user->id,'is_active'=>true]);
    unset($this->payload['document']['spo2']);$this->payload['document']['diagnosis']=[['id'=>$this->diagnosis->id,'primary'=>true],['id'=>$otherDiagnosis->id,'primary'=>true]];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertUnprocessable();expect(ClinicalNote::count())->toBe(0);
});

test('laboratory and radiology searches use active real catalogs and explicit orders',function(){
    $group=\App\Models\PathologyGroup::create(['group_code'=>'TEST-LAB','group_name'=>'Test Chemistry','is_active'=>true]);
    $sample=\App\Models\LabSample::create(['sample_code'=>'TEST-SAMPLE','sample_name'=>'Test Sample','is_active'=>true]);
    $lab=\App\Models\PathologyTest::create(['pathology_group_id'=>$group->id,'lab_sample_id'=>$sample->id,'test_name'=>'Catalog Test','service_code'=>'LAB-TEST','standard_price'=>'12.50','is_active'=>true]);
    $rg=\App\Models\DiagnosticGroup::create(['group_code'=>'TEST-XR','group_name'=>'Test Imaging','is_active'=>true]);
    $rad=\App\Models\DiagnosticTest::create(['diagnostic_group_id'=>$rg->id,'test_name'=>'Catalog Imaging','service_code'=>'RAD-TEST','standard_price'=>'35.75','is_active'=>true]);
    $this->getJson(clinicalUrl($this,'catalog').'?kind=laboratory&q=Chemistry')->assertOk()->assertJsonPath('results.0.id',$lab->id);
    $this->getJson(clinicalUrl($this,'catalog').'?kind=radiology&q=RAD-TEST')->assertOk()->assertJsonPath('results.0.id',$rad->id);
    $this->payload['document']['laboratory']=[['id'=>$lab->id],['id'=>$lab->id]];$this->payload['document']['radiology']=[['id'=>$rad->id]];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();expect(ClinicalOrder::count())->toBe(0);expect(count(ClinicalNote::first()->document['laboratory']))->toBe(1);
    $this->postJson(route('clinical.doctor-consultations.submit',[$this->visit,'laboratory']),['version'=>1])->assertOk();
    $this->postJson(route('clinical.doctor-consultations.submit',[$this->visit,'radiology']),['version'=>2])->assertOk();
    expect(ClinicalOrder::where('patient_id',$this->patient->id)->count())->toBe(2);
    $opd = route('patients.opd-services', $this->patient);
    $this->get($opd)->assertForbidden();
    $menu = Menu::firstOrCreate(['name' => 'Patients'], ['is_active' => true]);
    $submenu = Submenu::firstOrCreate(['route_name' => 'patients.index'], ['menu_id' => $menu->id, 'name' => 'Patients', 'is_active' => true]);
    Permission::create(['group_id' => $this->user->group_id, 'submenu_id' => $submenu->id, 'can_view' => true]);
    $this->get($opd)->assertOk()->assertDontSee('Catalog Imaging');
    $this->get($opd.'?doctor_id='.$this->doctor->id)->assertOk()
        ->assertSee('Catalog Test')->assertSee('12.50')->assertSee('Catalog Imaging')->assertSee('35.75');
    // Only today's unbilled requests belong on the payment screen, using the
    // hospital's day boundaries even when timestamps are stored in UTC.
    config(['app.timezone' => 'UTC']);
    foreach (['2026-11-03 20:59:59' => 0, '2026-11-03 21:00:00' => 2,
        '2026-11-04 20:59:59' => 2, '2026-11-04 21:00:00' => 0] as $stamp => $count) {
        DB::table('clinical_orders')->update(['created_at' => $stamp]);
        $this->get($opd.'?doctor_id='.$this->doctor->id)->assertOk()
            ->assertViewHas('orders', fn ($orders) => $orders->count() === $count);
    }
    config(['app.timezone' => 'Africa/Nairobi']);
    DB::table('clinical_orders')->update(['created_at' => now()]);
    $this->get($opd.'?doctor_id='.$this->doctors->last()->id)->assertOk()->assertDontSee('Catalog Imaging');
    Permission::where('submenu_id', $submenu->id)->update(['can_create' => true, 'can_approve' => true]);
    $journalMenu = Submenu::firstOrCreate(['route_name' => 'accounting.journals.index'], ['menu_id' => $menu->id, 'name' => 'Journals', 'is_active' => true]);
    Permission::create(['group_id' => $this->user->group_id, 'submenu_id' => $journalMenu->id, 'can_view' => true, 'can_post' => true]);
    $type = \App\Models\AccountType::create(['name' => 'OPD Test', 'code' => 'OPD', 'category' => 'asset', 'normal_balance' => 'debit']);
    $accounts = [];
    foreach ([
        ['billing', 'receivable_account', 'general'],
        ['laboratory', 'revenue_account', 'general'],
        ['laboratory', 'discount_account', 'laboratory'],
        ['receipts', 'receipt_account', 'laboratory'],
    ] as $i => [$settingGroup, $key, $area]) {
        $accounts[$key] = \App\Models\Account::create(['account_code' => 'OPD-'.$i, 'account_name' => $key, 'account_type_id' => $type->id, 'normal_balance' => $i === 1 ? 'credit' : 'debit', 'is_active' => true, 'is_postable' => true]);
        \App\Models\AccountingSetting::create(['setting_group' => $settingGroup, 'setting_key' => $key, 'service_area' => $area, 'account_id' => $accounts[$key]->id, 'is_default' => true, 'is_active' => true]);
    }
    \App\Models\Currency::create(['code' => 'USD', 'name' => 'US Dollar', 'symbol' => '$', 'decimal_places' => 2, 'is_active' => true]);
    $year = \App\Models\FiscalYear::create(['code' => '2026', 'name' => '2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open', 'is_current' => true]);
    \App\Models\AccountingPeriod::create(['fiscal_year_id' => $year->id, 'period_number' => 11, 'code' => '2026-11', 'name' => 'November', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'status' => 'open']);
    $added = \App\Models\PathologyTest::create(['pathology_group_id' => $group->id, 'lab_sample_id' => $sample->id, 'test_name' => 'Additional Test', 'service_code' => 'LAB-ADD', 'standard_price' => '7.50', 'is_active' => true]);
    $this->get($opd.'?doctor_id='.$this->doctor->id.'&service_area=laboratory')->assertOk()->assertSee('Additional Test')->assertSee('OPD-3');
    $payload = [
        'request_key' => (string) \Illuminate\Support\Str::uuid(), 'doctor_id' => $this->doctor->id, 'service_area' => 'laboratory',
        'order_ids' => [ClinicalOrder::where('kind', 'laboratory')->firstOrFail()->id], 'service_ids' => [$added->id],
        'discount_amount' => '2.00', 'approve_discount' => 1, 'discount_reason' => 'Approved OPD reduction',
        'payment_mode' => 'receipt', 'receipt_account_id' => $accounts['receipt_account']->id, 'paid_amount' => '10.00',
    ];
    $this->postJson($opd, [...$payload, 'discount_amount' => '20.00'])->assertUnprocessable();
    $this->post($opd, $payload)->assertRedirect();
    $this->post($opd, $payload)->assertRedirect();
    $this->postJson($opd, [...$payload, 'request_key' => (string) \Illuminate\Support\Str::uuid()])->assertUnprocessable();
    expect(\App\Models\OpdBill::count())->toBe(1);
    expect(DB::table('opd_bill_lines')->count())->toBe(2);
    $this->get($opd.'?doctor_id='.$this->doctor->id)->assertOk()
        ->assertViewHas('orders', fn ($orders) => $orders->count() === 1 && $orders->first()->kind === 'radiology');
    $this->get($opd.'?doctor_id='.$this->doctor->id.'&checkout=1')->assertOk()
        ->assertViewHas('orders', fn ($orders) => $orders->count() === 1 && $orders->first()->kind === 'radiology');
    $this->get($opd.'?doctor_id='.$this->doctor->id.'&service_area=laboratory')->assertOk()
        ->assertViewHas('orders', fn ($orders) => $orders->isEmpty());
    expect(\App\Models\JournalEntry::where('source_type', 'opd_laboratory_charge')->firstOrFail()->total_credit)->toBe('20.00');
    expect(\App\Models\JournalEntry::where('source_type', 'opd_laboratory_receipt')->firstOrFail()->total_debit)->toBe('10.00');
    expect(\App\Models\JournalEntry::count())->toBe(2);
    expect(\App\Models\JournalEntry::where('source_type', 'opd_laboratory_receipt')->firstOrFail()->description)
        ->toContain($this->patient->uhid, 'Partially paid');
    foreach (['full' => 'Paid in full', 'due' => 'Accounts receivable'] as $mode => $status) {
        $this->post($opd, [...$payload,
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
            'order_ids' => [], 'discount_amount' => '0.00', 'payment_mode' => $mode, 'paid_amount' => '0.00',
        ])->assertRedirect();
        $bill = \App\Models\OpdBill::latest('id')->firstOrFail();
        $entries = \App\Models\JournalEntry::where('source_id', (string) $bill->id)->get();
        expect($entries)->toHaveCount($mode === 'full' ? 2 : 1);
        foreach ($entries as $entry) {
            expect($entry->description)->toContain($this->patient->uhid, $status);
            expect($entry->total_debit)->toBe('7.50');
        }
    }
    $arBill = \App\Models\OpdBill::latest('id')->firstOrFail();
    $collectionUrl = route('patients.opd-services.payments.store', [$this->patient, $arBill]);
    $this->get($opd)->assertOk()->assertSee('On account (AR)')->assertSee('Record Payment');
    $collection = [
        'request_key' => (string) \Illuminate\Support\Str::uuid(),
        'payment_mode' => 'receipt', 'paid_amount' => '2.50',
        'receipt_account_id' => $accounts['receipt_account']->id,
    ];
    $this->postJson($collectionUrl, [...$collection, 'paid_amount' => '8.00'])->assertUnprocessable();
    $this->post($collectionUrl, $collection)->assertRedirect();
    $this->post($collectionUrl, $collection)->assertRedirect();
    expect($arBill->fresh()->balanceCents())->toBe(500);
    $this->post($collectionUrl, [...$collection,
        'request_key' => (string) \Illuminate\Support\Str::uuid(), 'payment_mode' => 'full', 'paid_amount' => null,
    ])->assertRedirect();
    expect($arBill->fresh()->balanceCents())->toBe(0);
    $collections = \App\Models\JournalEntry::where('source_type', 'opd_laboratory_collection')->where('reference', $arBill->reference())->orderBy('id')->get();
    expect($collections)->toHaveCount(2);
    expect($collections->last()->description)->toContain($this->patient->uhid, 'Paid in full');
    expect($collections->last()->lines()->where('account_id', $accounts['receivable_account']->id)->firstOrFail()->credit)->toBe('5.00');
    $this->get($opd.'?doctor_id='.$this->doctor->id.'&checkout=1')->assertOk()
        ->assertSee('Add Laboratory or Imaging Service')->assertSee('Catalog Imaging')
        ->assertSee('Patient Payment')->assertSee('value="full" selected', false);
    $combined = [
        'request_key' => (string) \Illuminate\Support\Str::uuid(), 'doctor_id' => $this->doctor->id,
        'payment_mode' => 'full', 'paid_amount' => '0.00', 'receipt_account_id' => $accounts['receipt_account']->id,
        'sections' => [
            'laboratory' => ['service_ids' => [$added->id], 'service_discounts' => [$added->id => '1.25'], 'approve_discount' => 1, 'discount_reason' => 'Approved lab item discount'],
            'radiology' => ['order_ids' => [ClinicalOrder::where('kind', 'radiology')->firstOrFail()->id]],
        ],
    ];
    $invalid = $combined;
    $invalid['sections']['laboratory']['service_discounts'][$added->id] = '7.50';
    $this->postJson($opd, $invalid)->assertUnprocessable()->assertJsonValidationErrors('discount_amount');
    $this->postJson($opd, $combined)->assertUnprocessable();
    expect(\App\Models\OpdBill::count())->toBe(3);
    \App\Models\AccountingSetting::create(['setting_group' => 'radiology', 'setting_key' => 'revenue_account',
        'service_area' => 'general', 'account_id' => $accounts['revenue_account']->id, 'is_default' => true, 'is_active' => true]);
    $this->postJson($opd, $combined)->assertUnprocessable();
    \App\Models\AccountingSetting::create(['setting_group' => 'receipts', 'setting_key' => 'receipt_account',
        'service_area' => 'radiology', 'account_id' => $accounts['receipt_account']->id, 'is_default' => true, 'is_active' => true]);
    $this->post($opd, $combined)->assertRedirect();
    $this->post($opd, $combined)->assertRedirect();
    expect(\App\Models\OpdBill::count())->toBe(5);
    $this->get($opd.'?doctor_id='.$this->doctor->id.'&checkout=1')->assertOk()
        ->assertViewHas('orders', fn ($orders) => $orders->isEmpty());
    expect(\App\Models\JournalEntry::where('source_type', 'opd_radiology_charge')->count())->toBe(1);
    expect(\App\Models\JournalEntry::where('source_type', 'opd_radiology_receipt')->firstOrFail()->total_debit)->toBe('35.75');
    $lineBill = \App\Models\OpdBill::where('service_area', 'laboratory')->latest('id')->firstOrFail();
    expect($lineBill->discount_amount)->toBe('1.25');
    expect($lineBill->paid_amount)->toBe('6.25');
    $this->get(route('patients.history', $this->patient))->assertOk()
        ->assertSee('Patient History')->assertSee('CON-TEST-1')->assertSee('Catalog Imaging')
        ->assertSee($lineBill->reference())->assertSee('View / Print Bill');
    $this->get(route('patients.history', ['patient' => $this->patient, 'bill' => $lineBill->id]))->assertOk()
        ->assertSee('Print Bill')->assertSee('Additional Test')->assertSee('1.25')->assertSee('6.25');
    $this->visit->update(['consultation_date' => '2026-11-03 10:00:00']);
    $historyResponse = $this->get(route('patients.history', $this->patient))->assertOk()
        ->assertSee('Do you want to print?')->assertSee('Visit 03/11/2026');
    expect($historyResponse->viewData('billsByDate')->get('2026-11-03')->pluck('id')->all())
        ->toContain(\App\Models\OpdBill::where('service_area', 'radiology')->latest('id')->firstOrFail()->id);
    $this->get(route('patients.history', ['patient'=>$this->patient, 'bill'=>$lineBill->id, 'print'=>1]))
        ->assertOk()->assertSee("window.addEventListener('load'", false);
    $foreignPatient = Patient::create(['uhid'=>'HISTORY-OTHER','first_name'=>'Other','gender'=>'male','mobile_number'=>'123','is_active'=>true]);
    $this->get(route('patients.history', ['patient' => $foreignPatient, 'bill' => $lineBill->id]))->assertNotFound();
    expect((float) DB::table('opd_bill_lines')->where('opd_bill_id', $lineBill->id)->value('discount_amount'))->toBe(1.25);
    expect(\App\Models\JournalEntry::where('source_type', 'opd_laboratory_charge')->where('source_id', (string) $lineBill->id)->firstOrFail()
        ->lines()->where('account_id', $accounts['discount_account']->id)->firstOrFail()->debit)->toBe('1.25');
    $lab->update(['is_active'=>false]);$this->getJson(clinicalUrl($this,'catalog').'?kind=laboratory&q=LAB-TEST')->assertOk()->assertJsonCount(0,'results');
    // Previously submitted historical services remain visible even after master deactivation.
    $this->payload['version']=3;$this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
});

test('medicine availability is store specific signed ledger stock and prescriptions do not issue it',function(){
    // The inventory FK target is outside this clinical test fixture; no GRN is fabricated.
    \Illuminate\Support\Facades\Schema::create('goods_receipt_items',fn($t)=>$t->id());
    $category=\App\Models\ItemCategory::create(['code'=>'MED','name'=>'Test Medicines','is_active'=>true]);
    $item=\App\Models\Item::create(['item_code'=>'MED-T','name'=>'Test Medicine','item_category_id'=>$category->id,'item_type'=>'medicine','unit'=>'tablets','selling_price'=>1.2,'is_active'=>true,'is_stock_item'=>true]);
    $pharmacy=\App\Models\Store::create(['store_code'=>'PH','name'=>'Pharmacy Store','store_type'=>'pharmacy','is_active'=>true]);
    $central=\App\Models\Store::create(['store_code'=>'CENTRAL','name'=>'Central Store','store_type'=>'central','is_active'=>true]);
    $source=1;
    foreach([[$pharmacy,'LIVE','2027-01-01',[10,-3]],[$pharmacy,'EXPIRED','2026-01-01',[20]],[$central,'CENTRAL','2027-01-01',[90]]] as [$store,$batchNo,$expiry,$quantities]){
        $batch=\App\Models\InventoryBatch::create(['store_id'=>$store->id,'item_id'=>$item->id,'batch_no'=>$batchNo,'expiry_date'=>$expiry,'identity_key'=>hash('sha256',$batchNo)]);
        foreach($quantities as $qty)DB::table('inventory_movements')->insert(['inventory_batch_id'=>$batch->id,'store_id'=>$store->id,'item_id'=>$item->id,'item_code'=>$item->item_code,'item_name'=>$item->name,'unit'=>$item->unit,'movement_type'=>$qty>0?'receipt':'transfer_out','movement_date'=>today(),'quantity'=>$qty,'unit_acquisition_cost'=>1,'total_value'=>$qty,'currency_code'=>'USD','source_type'=>'test','source_id'=>$source++,'source_line_id'=>1,'reference_no'=>'TEST-'.$source,'posted_at'=>now()]);
    }
    $url=clinicalUrl($this,'catalog').'?kind=prescription&store_id='.$pharmacy->id;
    $this->getJson($url)->assertOk()->assertJsonPath('results.0.available',7)->assertJsonCount(1,'results.0.batches');
    $this->getJson(clinicalUrl($this,'catalog').'?kind=prescription&store_id='.$central->id)->assertForbidden();
    $this->payload['document']['prescription']=[['id'=>$item->id,'store_id'=>$pharmacy->id,'dose'=>1,'dose_unit'=>'tablet','route'=>'oral','frequency'=>'BD','days'=>5,'quantity'=>10,'instructions'=>'Clinician instructions']];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    $this->postJson(route('clinical.doctor-consultations.submit',[$this->visit,'prescription']),['version'=>1])->assertOk();
    expect(ClinicalOrder::first()->status)->toBe('pending');expect(DB::table('inventory_movements')->count())->toBe(4);expect(DB::table('journal_entries')->count())->toBe(0);
    expect(app(ClinicalCatalog::class)->stock($item->id,$pharmacy->id)['available'])->toBe(7.0);
});

test('incomplete admission referral is rejected without partial clinical records',function(){
    $this->payload['document']['refer_admission']=true;$this->payload['document']['department_id']=$this->doctor->employee->department_id;
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertUnprocessable();
    expect(ClinicalNote::count())->toBe(0);expect(ClinicalOrder::count())->toBe(0);
});

test('unsigned incomplete medication cannot enter pharmacy queue even if saved as draft',function(){
    $category=\App\Models\ItemCategory::create(['code'=>'DRAFT-M','name'=>'Draft Medicine','is_active'=>true]);
    $item=\App\Models\Item::create(['item_code'=>'DRAFT-M','name'=>'Draft Medicine','item_category_id'=>$category->id,'item_type'=>'medicine','unit'=>'mL','is_active'=>true]);
    $store=\App\Models\Store::create(['store_code'=>'DRAFT-PH','name'=>'Draft Pharmacy','store_type'=>'pharmacy','is_active'=>true]);
    $this->payload['document']['prescription']=[['id'=>$item->id,'store_id'=>$store->id,'dose'=>5,'dose_unit'=>'mL','frequency'=>'PRN','days'=>3]];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    $this->postJson(route('clinical.doctor-consultations.submit',[$this->visit,'prescription']),['version'=>1])->assertUnprocessable();
    expect(ClinicalOrder::count())->toBe(0);
});

test('compact dosage days and total prescription saves and submits without obsolete required fields',function(){
    $category=\App\Models\ItemCategory::create(['code'=>'COMPACT','name'=>'Compact Medicines','is_active'=>true]);
    $item=\App\Models\Item::create(['item_code'=>'COMPACT-M','name'=>'Existing Medicine','item_category_id'=>$category->id,'item_type'=>'medicine','unit'=>'capsule','is_active'=>true]);
    $store=\App\Models\Store::create(['store_code'=>'COMPACT-PH','name'=>'Pharmacy','store_type'=>'pharmacy','is_active'=>true]);
    $this->payload['document']['prescription']=[['id'=>$item->id,'store_id'=>$store->id,'instructions'=>'Clinician-entered complete dosage instructions','days'=>3,'quantity'=>6]];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    $this->postJson(route('clinical.doctor-consultations.submit',[$this->visit,'prescription']),['version'=>1])->assertOk();
    $order=ClinicalOrder::first();expect($order->details['instructions'])->toBe('Clinician-entered complete dosage instructions');expect($order->details['quantity'])->toBe(6);expect($order->details['days'])->toBe(3);
    expect($order->status)->toBe('pending');expect(DB::table('inventory_movements')->count())->toBe(0);expect(DB::table('journal_entries')->count())->toBe(0);
});

test('finalize submits all selected services once while draft keeps selections editable',function(){
    $this->payload['document']['procedure']=[['text'=>'Selected clinical procedure']];
    $this->get(clinicalUrl($this,'show'))->assertOk()->assertDontSee('data-submit=',false)->assertDontSee('Sign &amp; Submit Prescription',false);
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();expect(ClinicalOrder::count())->toBe(0);
    $this->payload['version']=1;
    $visitPermissions = Permission::where('group_id', $this->user->group_id)
        ->whereHas('submenu', fn ($q) => $q->where('route_name', 'like', 'doctor.visits.%'));
    $visitPermissions->update(['can_create' => false]);
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertForbidden()
        ->assertJsonPath('message', 'Creating service orders requires Create permission in the Doctor menu.');
    expect(ClinicalOrder::count())->toBe(0);
    expect(ClinicalNote::first()->version)->toBe(1);
    $visitPermissions->update(['can_create' => true]);
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertOk()->assertJsonPath('version',3);
    expect(ClinicalOrder::count())->toBe(1);expect($this->visit->fresh()->status)->toBe('completed');
    $this->payload['version']=3;
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertOk();expect(ClinicalOrder::count())->toBe(1);
    $this->travel(24)->hours();$this->payload['version']=4;
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertForbidden();
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertForbidden();
});

test('invalid prescription rolls back finalization and every service order together',function(){
    $category=\App\Models\ItemCategory::create(['code'=>'ATOMIC','name'=>'Medicines','is_active'=>true]);
    $item=\App\Models\Item::create(['item_code'=>'ATOMIC-M','name'=>'Existing medicine','item_category_id'=>$category->id,'item_type'=>'medicine','unit'=>'capsule','is_active'=>true]);
    $store=\App\Models\Store::create(['store_code'=>'ATOMIC-PH','name'=>'Pharmacy','store_type'=>'pharmacy','is_active'=>true]);
    $this->payload['document']['procedure']=[['text'=>'Selected procedure']];
    $this->payload['document']['prescription']=[['id'=>$item->id,'store_id'=>$store->id]];
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertUnprocessable();
    expect(ClinicalOrder::count())->toBe(0);expect(ClinicalNote::count())->toBe(0);expect($this->visit->fresh()->status)->toBe('waiting');
    expect(DB::table('clinical_revisions')->count())->toBe(0);
});

test('doctor may finalize relevant clinical sections without mandatory assessment or diagnosis',function(){
    $this->payload['document']['assessment']=null;
    $this->payload['document']['diagnosis']=[];
    $this->payload['document']['remarks']='Doctor recorded the relevant visit notes.';
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertOk();
    expect($this->visit->fresh()->status)->toBe('completed');
    expect(ClinicalNote::first()->document['diagnosis'])->toBe([]);
    expect(ClinicalNote::first()->finalized_at)->not->toBeNull();
    expect(ClinicalOrder::count())->toBe(0);
    expect(DB::table('journal_entries')->count())->toBe(0);
});

test('finalized treating doctor visit offers confirmed editing from history until the original 24 hour deadline',function(){
    Permission::where('group_id',$this->user->group_id)->update(['can_approve'=>false]);
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertOk();
    $this->seed(\Database\Seeders\DoctorVisitsMenuSeeder::class);
    Permission::where('group_id', $this->user->group_id)
        ->whereHas('submenu', fn ($q) => $q->where('route_name', 'doctor.visits.finalized'))
        ->update(['can_edit' => true]);
    Permission::where('group_id', $this->user->group_id)
        ->whereHas('submenu', fn ($q) => $q->where('route_name', 'clinical.doctor-consultations.index'))
        ->update(['can_view' => false, 'can_edit' => false]);
    $this->get(clinicalUrl($this,'show'))->assertOk()->assertSee('id="cwEdit"',false)->assertDontSee('id="cwSave"',false);
    $this->get(clinicalUrl($this,'show').'?history='.$this->visit->id)->assertOk()->assertSee('id="cwEdit"',false);
    $this->get(clinicalUrl($this,'show').'?edit=1')->assertOk()->assertSee('id="cwSave"',false)->assertDontSee('Amendment reason');
    $this->travel(23)->hours();$this->payload['version']=1;
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    $this->travel(1)->hours();
    $this->get(clinicalUrl($this,'show').'?edit=1')->assertOk()->assertDontSee('id="cwEdit"',false)->assertDontSee('id="cwSave"',false)->assertSee('The 24-hour editing window ended')->assertSee('Editing deadline:');
    $this->payload['version']=2;$this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertForbidden();
});

test('pending finalized prescription can be corrected within 24 hours with its original snapshot retained',function(){
    $category=\App\Models\ItemCategory::create(['code'=>'EDIT-RX','name'=>'Medicine','is_active'=>true]);
    $item=\App\Models\Item::create(['item_code'=>'EDIT-M','name'=>'Existing Medicine','item_category_id'=>$category->id,'item_type'=>'medicine','unit'=>'capsule','is_active'=>true]);
    $store=\App\Models\Store::create(['store_code'=>'EDIT-PH','name'=>'Pharmacy','store_type'=>'pharmacy','is_active'=>true]);
    $this->payload['document']['prescription']=[['id'=>$item->id,'store_id'=>$store->id,'frequency'=>'QID','days'=>2]];
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertOk();
    $finalized=ClinicalNote::first()->finalized_at->toDateTimeString();
    $this->payload['version']=2;$this->payload['reason']='Correct prescribed duration';$this->payload['document']['prescription'][0]['days']=3;
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk()->assertJsonPath('document.prescription.0.quantity',12);
    expect(ClinicalOrder::count())->toBe(1);expect((int)ClinicalOrder::first()->details['quantity'])->toBe(12);
    expect(ClinicalNote::first()->finalized_at->toDateTimeString())->toBe($finalized);
    $original=json_decode(DB::table('clinical_revisions')->where('action','finalize')->value('after_document'),true);
    expect((int)$original['prescription'][0]['quantity'])->toBe(8);
});

test('editing removes pending medicines and laboratory tests with cancellation history and no duplicate on readdition',function(){
    $group=\App\Models\PathologyGroup::create(['group_code'=>'REMOVE-L','group_name'=>'Laboratory','is_active'=>true]);
    $sample=\App\Models\LabSample::create(['sample_code'=>'REMOVE-S','sample_name'=>'Specimen','is_active'=>true]);
    $lab=\App\Models\PathologyTest::create(['pathology_group_id'=>$group->id,'lab_sample_id'=>$sample->id,'test_name'=>'Existing Lab','service_code'=>'REMOVE-LAB','is_active'=>true]);
    $category=\App\Models\ItemCategory::create(['code'=>'REMOVE-RX','name'=>'Medicine','is_active'=>true]);
    $item=\App\Models\Item::create(['item_code'=>'REMOVE-M','name'=>'Existing Medicine','item_category_id'=>$category->id,'item_type'=>'medicine','unit'=>'capsule','is_active'=>true]);
    $store=\App\Models\Store::create(['store_code'=>'REMOVE-PH','name'=>'Pharmacy','store_type'=>'pharmacy','is_active'=>true]);
    $rx=['id'=>$item->id,'store_id'=>$store->id,'frequency'=>'QID','days'=>2];
    $this->payload['document']['laboratory']=[['id'=>$lab->id]];$this->payload['document']['prescription']=[$rx];
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertOk();
    $references=ClinicalOrder::pluck('reference','id')->all();
    $this->payload['version']=ClinicalNote::first()->version;$this->payload['reason']='Remove incorrectly selected services';
    $this->payload['document']['laboratory']=[];$this->payload['document']['prescription']=[];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk()->assertJsonCount(0,'document.laboratory')->assertJsonCount(0,'document.prescription');
    expect(ClinicalOrder::where('status','cancelled')->count())->toBe(2);expect(DB::table('clinical_revisions')->whereIn('action',['cancel_laboratory','cancel_prescription'])->count())->toBe(2);
    $this->payload['version']=ClinicalNote::first()->version;$this->payload['document']['laboratory']=[['id'=>$lab->id]];$this->payload['document']['prescription']=[$rx];
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertOk();
    expect(ClinicalOrder::count())->toBe(2);expect(ClinicalOrder::where('status','pending')->count())->toBe(2);expect(ClinicalOrder::pluck('reference','id')->all())->toBe($references);
    ClinicalOrder::where('kind','laboratory')->update(['status'=>'processing']);
    $this->payload['version']=ClinicalNote::first()->version;$this->payload['document']['laboratory']=[];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertUnprocessable();
    expect(ClinicalOrder::where('kind','laboratory')->first()->status)->toBe('processing');
});

test('dosage schedule calculates total server side and QID for two days is eight scheduled doses',function(){
    $category=\App\Models\ItemCategory::create(['code'=>'SCHEDULE','name'=>'Medicine','is_active'=>true]);
    $item=\App\Models\Item::create(['item_code'=>'SCHEDULE-M','name'=>'Existing Syrup','item_category_id'=>$category->id,'item_type'=>'medicine','unit'=>'bottle','is_active'=>true]);
    $store=\App\Models\Store::create(['store_code'=>'SCHEDULE-PH','name'=>'Pharmacy','store_type'=>'pharmacy','is_active'=>true]);
    $this->payload['document']['prescription']=[['id'=>$item->id,'store_id'=>$store->id,'frequency'=>'QID','days'=>2,'quantity'=>999]];
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk()->assertJsonPath('document.prescription.0.quantity',8)->assertJsonPath('document.prescription.0.quantity_basis','administrations');
    $this->payload['version']=1;$this->payload['document']['prescription'][0]['frequency']='PRN';$this->payload['document']['prescription'][0]['quantity']=3;
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk()->assertJsonPath('document.prescription.0.quantity',3)->assertJsonPath('document.prescription.0.quantity_basis','dispensing_units');
});

test('permission seeding preserves custom grants and finalized originals cannot be rolled back',function(){
    $p=Permission::where('group_id',$this->user->group_id)->first();$p->update(['can_approve'=>false]);
    $this->seed(ClinicalWorkspaceMenuSeeder::class);expect($p->fresh()->can_approve)->toBeFalse();
    $this->postJson(clinicalUrl($this,'finalize'),$this->payload)->assertOk();
    expect(fn()=>(require database_path('migrations/2026_11_04_140000_create_clinical_workspace.php'))->down())->toThrow(RuntimeException::class);
    expect(ClinicalNote::count())->toBe(1);
    $this->payload['version']=1;$this->payload['reason']='Treating doctor amendment within 24 hours';$this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
});

test('clinical pages render JavaScript and print fixtures using only isolated patient data',function(){
    $dir=storage_path('app/clinical-qa');if(!is_dir($dir))mkdir($dir,0777,true);
    $this->payload['document']['symptom']=[['id'=>$this->symptom->id]];
    $this->payload['document']['procedure']=[['text'=>'Recorded procedure']];
    $this->payload['document']['temperature']=37;$this->payload['document']['vitals_time']=now()->format('Y-m-d\TH:i');
    $this->postJson(clinicalUrl($this,'draft'),$this->payload)->assertOk();
    $response=$this->get(clinicalUrl($this,'show'))->assertOk()->assertSee('Recorded symptom')->assertSee('DRAFT')->assertSee('Unsubmitted selection');
    file_put_contents($dir.'/workspace.html',$response->getContent());
    $sub=Submenu::where('route_name','clinical.orders.laboratory')->first();Permission::create(['group_id'=>$this->user->group_id,'submenu_id'=>$sub->id,'can_view'=>true,'can_edit'=>true]);
    $response=$this->get(route('clinical.orders.laboratory'))->assertOk();file_put_contents($dir.'/queue.html',$response->getContent());
    $response=$this->get(route('dashboards.doctor'))->assertOk()->assertSee('doctorMobileCards');file_put_contents($dir.'/dashboard.html',$response->getContent());
});

