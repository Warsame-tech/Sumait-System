<?php

namespace Database\Seeders;

use App\Models\{Group, Menu, Permission, Submenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PatientOutstandingMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::firstOrCreate(['name'=>'Reports'],['icon'=>'chart-column','sort_order'=>20,'is_active'=>true]);
            $submenu = Submenu::firstOrCreate(['route_name'=>'reports.patient-outstanding.index'],
                ['menu_id'=>$menu->id,'name'=>'Patient Outstanding Payments','icon'=>'wallet','sort_order'=>2,'is_active'=>true]);
            foreach (Group::where('name','Super Administrator')->where('is_active',true)->get() as $group) {
                Permission::firstOrCreate(['group_id'=>$group->id,'submenu_id'=>$submenu->id],['can_view'=>true]);
            }
        });
    }
}
