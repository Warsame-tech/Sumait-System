<?php
// Read-only check of installed routes. Never saves care, service, access or financial records.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['session.driver' => 'array', 'cache.default' => 'array']);
set_exception_handler(function (Throwable $e): void { fwrite(STDERR, $e->getMessage().PHP_EOL); exit(1); });
$tables = ['patients','employees','doctors','consultations','clinical_notes','clinical_orders','opd_bills','opd_bill_lines','pharmacy_sales','pharmacy_sale_items',
    'journal_entries','journal_entry_lines','inventory_movements','rooms','beds','inpatient_admissions','inpatient_bed_assignments','accounting_settings','users','permissions',
    'nursing_entries','nursing_room_access','nursing_stays','nursing_service_requests','nursing_service_items','nursing_doctor_transfers','accounting_audit_logs'];
$snapshot = function () use ($tables) {
    $data=[];
    foreach ($tables as $table) { $rows=\Illuminate\Support\Facades\DB::table($table)->orderBy('id')->get();$data[$table]=['count'=>$rows->count(),'digest'=>hash('sha256',$rows->toJson())]; }
    return $data;
};
$before=$snapshot();
$user=\App\Models\User::where('username','admin')->where('is_active',true)->firstOrFail();
\Illuminate\Support\Facades\Auth::setUser($user);
$kernel=$app->make(\Illuminate\Contracts\Http\Kernel::class);$routes=[];
$get=function($url,bool $json=false)use($kernel,&$routes){
    $request=\Illuminate\Http\Request::create($url,'GET',server:$json?['HTTP_ACCEPT'=>'application/json']:[]);
    $response=$kernel->handle($request);$routes[$url]=$response->getStatusCode();
    if($response->getStatusCode()!==200)throw new RuntimeException('Nursing read check failed: '.$url.' ('.$response->getStatusCode().')');
    return $response;
};
foreach(['/nursing','/nursing?view=beds','/nursing/charts','/nursing/service-requests','/nursing/room-access']as$url)$get($url);
$active=\App\Models\InpatientAdmission::where('status','active')->first();
if($active){
    $chart=$get('/nursing/admissions/'.$active->id);
    foreach(['Patient Chart','Admission Service Requests','Discharge Intimation','Nursing Assessment','Africa/Mogadishu']as$text)if(!str_contains($chart->getContent(),$text))throw new RuntimeException('Nursing chart missing '.$text);
    $get('/nursing/admissions/'.$active->id.'/catalog?kind=procedure&search=',$json=true);
    $get('/patients/'.$active->patient_id.'/history');
}
$after=$snapshot();if($before!==$after)throw new RuntimeException('Read-only nursing check changed hospital data.');
$result=['passed'=>true,'checked_at'=>now()->toIso8601String(),'timezone'=>config('app.timezone'),'routes'=>$routes,'hospital_records_unchanged'=>true,
    'existing_active_admission_chart_checked'=>(bool)$active,'counts'=>array_map(fn($row)=>$row['count'],$after)];
file_put_contents(storage_path('app/nursing-live-check.json'),json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
