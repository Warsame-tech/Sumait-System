<?php

namespace App\Services;

use App\Models\{BiometricAttendanceLog, BiometricDevice, BiometricEmployeeMapping, Employee};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class BiometricPresenceReport
{
    public function build(Request $request, BiometricDevice $device): array
    {
        $f=$request->validate(['from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from',
            'workweek'=>'required|in:weekdays,six_days,every_day','population'=>'required|in:mapped,all_active,all_registered','data_complete'=>'required|boolean']);
        $start=CarbonImmutable::parse($f['from'],$device->timezone)->startOfDay();
        $end=CarbonImmutable::parse($f['to'],$device->timezone)->startOfDay();
        abort_if($start->diffInDays($end)>366,422,'Select at most 367 calendar days.');
        $today=CarbonImmutable::now($device->timezone)->startOfDay();
        abort_if($end>$today,422,'Future dates cannot be reported.');
        $maps=BiometricEmployeeMapping::where('device_id',$device->id)->get();
        $employees=Employee::whereIn('employment_status',$f['population']==='all_registered'?['active','pending_hr']:['active'])
            ->when($f['population']==='mapped',fn($q)=>$q->whereIn('id',$maps->pluck('employee_id')->unique()))->orderBy('employee_no')->get();
        $logs=BiometricAttendanceLog::where('device_id',$device->id)->where('device_local_timestamp','>=',$start->format('Y-m-d H:i:s'))
            ->where('device_local_timestamp','<',$end->addDay()->format('Y-m-d H:i:s'))->get();
        $punches=[];$unmatched=0;
        foreach($logs as $log){
            if(!$log->employee_id){$unmatched++;continue;}
            $punches[$log->employee_id][substr($log->device_local_timestamp,0,10)]=true;
        }
        $summary=['employees'=>$employees->count(),'expected_days'=>0,'present_days'=>0,'absent_days'=>0,'pending_days'=>0,'excluded_days'=>0,'unmatched_events'=>$unmatched];
        $daily=[];$rows=[];
        foreach($employees as $employee){
            $row=['employee_no'=>$employee->employee_no,'name'=>$employee->full_name,'hr_status'=>$employee->employment_status==='pending_hr'?'Pending HR details':'Active','expected_days'=>0,'present_days'=>0,'absent_days'=>0,'pending_days'=>0,'excluded_days'=>0];
            for($day=$start;$day<=$end;$day=$day->addDay()){
                $key=$day->format('Y-m-d');
                $daily[$key]??=['date'=>$key,'present'=>0,'absent'=>0,'pending'=>0,'excluded'=>0];
                $working=$f['workweek']==='every_day'||($f['workweek']==='weekdays'?$day->isWeekday():!$day->isSunday());
                $hired=!$employee->hire_date||$day->format('Y-m-d') >= $employee->hire_date->format('Y-m-d');
                $eligible=in_array($f['population'],['all_active','all_registered'],true)||$maps->contains(function($m)use($employee,$day,$device){
                    $a=CarbonImmutable::parse($m->effective_from,'UTC')->setTimezone($device->timezone);
                    $b=$m->ended_at?CarbonImmutable::parse($m->ended_at,'UTC')->setTimezone($device->timezone):null;
                    return $m->employee_id===$employee->id&&$a<$day->addDay()&&(!$b||$b>$day);
                });
                if(!$working||!$hired||!$eligible){$status='excluded';}
                else{
                    $row['expected_days']++;
                    if(isset($punches[$employee->id][$key]))$status='present';
                    // Missing punches are not final absences on an open day, with
                    // incomplete import evidence or unresolved employee identities.
                    elseif($employee->employment_status==='pending_hr'||$day->isSameDay($today)||!$f['data_complete']||$unmatched>0)$status='pending';
                    else $status='absent';
                }
                $row[$status.'_days']++;$daily[$key][$status]++;
            }
            foreach(['expected_days','present_days','absent_days','pending_days','excluded_days'] as $field)$summary[$field]+=$row[$field];
            $rows[]=$row;
        }
        return ['range'=>['from'=>$f['from'],'to'=>$f['to'],'timezone'=>$device->timezone],'rules'=>$f,'summary'=>$summary,'daily'=>array_values($daily),'employees'=>$rows,
            'notice'=>'Presence = at least one mapped punch on an expected date. Counts are employee-days, not punches. Absence is provisional: no shifts, leave, holidays or historical employment status are applied. Employees awaiting HR details show recorded presence; missing punches stay pending until HR confirms employment details. Today stays pending when no punch exists. Resolve unmatched events and confirm complete data before counting missing punches as absent.'];
    }
}
