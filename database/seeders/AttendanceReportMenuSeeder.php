<?php

namespace Database\Seeders;

use App\Models\{Submenu,Permission};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AttendanceReportMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function(){
            $hr=Submenu::where('route_name','employees.index')->firstOrFail();
            $report=Submenu::updateOrCreate(['route_name'=>'hr.attendance-reports.index'],[
                'menu_id'=>$hr->menu_id,'name'=>'Attendance Report','icon'=>'calendar-check',
                'description'=>'Present and absent counts between selected dates','sort_order'=>$hr->sort_order+3,'is_active'=>true,
            ]);
            // Reuse existing explicit HR access, without enrolling other groups.
            $source=Submenu::where('route_name','hr.biometric-devices.index')->first();
            if($source)Permission::where('submenu_id',$source->id)->where('can_view',true)->each(function($permission)use($report){
                Permission::firstOrCreate(['group_id'=>$permission->group_id,'submenu_id'=>$report->id],['can_view'=>true]);
            });
        });
    }
}
