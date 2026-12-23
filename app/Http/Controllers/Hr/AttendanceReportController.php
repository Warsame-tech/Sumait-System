<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\BiometricDevice;
use App\Services\BiometricPresenceReport;
use Illuminate\Http\Request;

class AttendanceReportController extends Controller
{
    public function index(Request $request, BiometricPresenceReport $report)
    {
        $devices=BiometricDevice::orderBy('name')->get(['id','name','timezone']);
        $result=null;
        if($request->has('generate')){
            $data=$request->validate(['device_id'=>'required|integer|exists:biometric_devices,id']);
            $device=BiometricDevice::findOrFail($data['device_id']);
            // Hospital rule explicitly selected by the user; do not accept alternate
            // population/calendar settings from the standalone report form.
            $request->merge(['workweek'=>'every_day','population'=>'all_registered','data_complete'=>$request->boolean('data_complete')]);
            $result=$report->build($request,$device);
        }
        return view('hr.attendance-reports.index',compact('devices','result'));
    }
}
