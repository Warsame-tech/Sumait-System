<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\{Employee,BiometricDevice,BiometricDeviceUser,BiometricEmployeeMapping,BiometricAttendanceLog};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EmployeeBiometricMappingController extends Controller
{
    public function show(Employee $employee)
    {
        return response()->json(['employee'=>['id'=>$employee->id,'employee_no'=>$employee->employee_no,'name'=>$employee->full_name],
            'devices'=>BiometricDevice::orderBy('name')->get(['id','name']),
            'users'=>BiometricDeviceUser::orderBy('name')->get(['device_id','device_user_id','name']),
            'mappings'=>BiometricEmployeeMapping::where('employee_id',$employee->id)->where('active_slot',1)->get(['device_id','device_user_id','effective_from'])]);
    }

    public function store(Request $request,Employee $employee)
    {
        $data=$request->validate(['device_id'=>'required|exists:biometric_devices,id','device_user_id'=>['required','regex:/\A[A-Za-z0-9_-]{1,32}\z/'],
            'effective_from'=>'required|date_format:Y-m-d H:i:s|before_or_equal:now','reconcile'=>'required|boolean']);
        $updated=DB::transaction(function()use($data,$employee){
            BiometricDevice::whereKey($data['device_id'])->lockForUpdate()->firstOrFail();
            $known=BiometricDeviceUser::where('device_id',$data['device_id'])->get()->first(fn($u)=>$u->device_user_id===$data['device_user_id']);
            abort_unless($known,422,'Select a User ID already read from this device.');
            $mapping=BiometricEmployeeMapping::where('device_id',$data['device_id'])->exactUserId($data['device_user_id'])->where('active_slot',1)->first();
            abort_if($mapping && $mapping->employee_id!==$employee->id,422,'This device User ID already belongs to another employee. Resolve that mapping before changing ownership.');
            if(!$mapping){
                $latest=BiometricEmployeeMapping::where('device_id',$data['device_id'])->exactUserId($data['device_user_id'])->orderByDesc('effective_from')->first();
                abort_if($latest && $data['effective_from']<=($latest->ended_at??$latest->effective_from),422,'Effective date overlaps mapping history.');
                $mapping=BiometricEmployeeMapping::create(['device_id'=>$data['device_id'],'device_user_id'=>$data['device_user_id'],'employee_id'=>$employee->id,'effective_from'=>$data['effective_from'],'active_slot'=>1]);
            }
            if(!$data['reconcile'])return 0;
            // Explicitly approved resolution only: existing mapped history is immutable.
            return BiometricAttendanceLog::where('device_id',$data['device_id'])->whereNull('employee_id')->where('event_timestamp','>=',$mapping->effective_from)
                ->whereRaw(DB::getDriverName()==='mysql'?'BINARY device_user_id = ?':'device_user_id COLLATE BINARY = ?',[$data['device_user_id']])
                ->update(['employee_id'=>$employee->id,'mapping_id'=>$mapping->id,'import_status'=>'mapped']);
        });
        Log::info('Employee biometric mapping saved',['actor_id'=>$request->user()->id,'employee_id'=>$employee->id,'device_id'=>$data['device_id'],'resolved_logs'=>$updated]);
        return response()->json(['message'=>'Employee mapping saved. '.$updated.' previously unmatched punches linked.','resolved_logs'=>$updated]);
    }
}
