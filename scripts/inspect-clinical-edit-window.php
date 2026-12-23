<?php
// Read-only diagnosis of an existing consultation's edit window; no patient details are printed.
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$visit=\App\Models\Consultation::where('consultation_no',$argv[1]??'')->firstOrFail();
$note=\App\Models\ClinicalNote::where('consultation_id',$visit->id)->first();
$user=\App\Models\User::where('employee_id',$visit->doctor->employee_id)->where('is_active',true)->first();
$deadline=$note?->finalized_at?->copy()->addHours(24);
echo json_encode(['consultation_no'=>$visit->consultation_no,'application_timezone'=>config('app.timezone'),'server_now'=>now()->toIso8601String(),'finalized_at'=>$note?->finalized_at?->toIso8601String(),'editable_until'=>$deadline?->toIso8601String(),'hours_since_finalized'=>$note?->finalized_at?->diffInSeconds(now())/3600,'within_24_hours'=>$deadline?->isFuture(),'doctor_account_found'=>(bool)$user,'edit_permission'=>$user?app(\App\Services\Clinical\ClinicalAccess::class)->can($user,'can_edit'):null,'server_editable'=>$user?app(\App\Services\Clinical\ClinicalWorkspace::class)->editable($user,$visit,$note):null],JSON_PRETTY_PRINT).PHP_EOL;
