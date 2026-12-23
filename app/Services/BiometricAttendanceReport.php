<?php

namespace App\Services;

use App\Models\{BiometricAttendanceLog, BiometricDevice};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BiometricAttendanceReport
{
    public function rows(Request $request, BiometricDevice $device): array
    {
        $filters=$request->validate([
            'from'=>'nullable|date_format:Y-m-d', 'to'=>'nullable|date_format:Y-m-d|after_or_equal:from',
            'mapping_status'=>'nullable|in:all,mapped,unmatched',
            'device_user_id'=>['nullable','regex:/\A[A-Za-z0-9_-]{1,32}\z/'],
        ]);
        $from=$filters['from']??CarbonImmutable::now($device->timezone)->startOfMonth()->format('Y-m-d');
        $to=$filters['to']??CarbonImmutable::now($device->timezone)->format('Y-m-d');
        abort_if($to<$from,422,'End date must be on or after start date.');
        $until=CarbonImmutable::createFromFormat('!Y-m-d',$to,$device->timezone)->addDay()->format('Y-m-d');
        $base=BiometricAttendanceLog::query()->where('biometric_attendance_logs.device_id',$device->id);
        $total=(clone $base)->count();
        $query=$base->leftJoin('biometric_device_users as du',function($join){
            $join->on('du.device_id','=','biometric_attendance_logs.device_id');
            $join->whereRaw(DB::getDriverName()==='mysql'?'BINARY du.device_user_id = BINARY biometric_attendance_logs.device_user_id':'du.device_user_id COLLATE BINARY = biometric_attendance_logs.device_user_id COLLATE BINARY');
        })->with('employee:id,employee_no,first_name,last_name')
            ->where('device_local_timestamp','>=',$from.' 00:00:00')->where('device_local_timestamp','<',$until.' 00:00:00');
        if(($filters['mapping_status']??'all')==='mapped')$query->whereNotNull('biometric_attendance_logs.employee_id');
        if(($filters['mapping_status']??'all')==='unmatched')$query->whereNull('biometric_attendance_logs.employee_id');
        if(!empty($filters['device_user_id'])){
            $query->whereRaw(DB::getDriverName()==='mysql'?'BINARY biometric_attendance_logs.device_user_id = ?':'biometric_attendance_logs.device_user_id COLLATE BINARY = ?',[$filters['device_user_id']]);
        }
        $search=mb_substr((string)$request->input('search.value',''),0,100);
        if($search!=='')$query->where(function($q)use($search){
            $q->where('biometric_attendance_logs.device_user_id','like','%'.$search.'%')->orWhere('du.name','like','%'.$search.'%')
                ->orWhereHas('employee',fn($e)=>$e->where('employee_no','like','%'.$search.'%')->orWhere('first_name','like','%'.$search.'%')->orWhere('last_name','like','%'.$search.'%'));
        });
        $count=(clone $query)->count();
        $mapped=(clone $query)->whereNotNull('biometric_attendance_logs.employee_id')->count();
        $summary=['events'=>$count,'users'=>(clone $query)->distinct()->count('biometric_attendance_logs.device_user_id'),'mapped'=>$mapped,'unmatched'=>$count-$mapped];
        $rows=$query->select('biometric_attendance_logs.*','du.name as device_user_name')->orderByDesc('device_local_timestamp')->orderByDesc('biometric_attendance_logs.id')
            ->skip(max(0,(int)$request->input('start',0)))->take(max(1,min(100,(int)$request->input('length',10))))->get();
        return ['draw'=>(int)$request->input('draw',0),'recordsTotal'=>$total,'recordsFiltered'=>$count,'summary'=>$summary,'range'=>['from'=>$from,'to'=>$to,'timezone'=>$device->timezone],'data'=>$rows];
    }
}
