<?php
namespace Database\Seeders;

use App\Models\{Group, Menu, Permission, Submenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ClinicalWorkspaceMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::firstOrCreate(['name'=>'Clinical'],['icon'=>'stethoscope','sort_order'=>7,'is_active'=>true]);
            $workspace = Submenu::firstOrCreate(['route_name'=>'clinical.doctor-consultations.index'],['menu_id'=>$menu->id,'name'=>'Doctor Consultations','icon'=>'clipboard-plus','sort_order'=>20,'is_active'=>true]);
            // Initialize only the existing Doctor group. Supervisor/correction and service queue grants remain explicit.
            $doctor = Group::where('name','Doctor')->where('is_active',true)->first();
            if ($doctor) Permission::firstOrCreate(['group_id'=>$doctor->id,'submenu_id'=>$workspace->id],['can_view'=>true,'can_create'=>true,'can_edit'=>true,'can_approve'=>true]);
            foreach (['laboratory'=>'Laboratory Orders','radiology'=>'Radiology Orders','procedure'=>'Procedure Orders','prescription'=>'Pharmacy Queue'] as $kind=>$label) {
                Submenu::firstOrCreate(['route_name'=>'clinical.orders.'.$kind],['menu_id'=>$menu->id,'name'=>$label,'icon'=>'clipboard-list','sort_order'=>21+array_search($kind,['laboratory','radiology','procedure','prescription']),'is_active'=>true]);
            }
        });
    }
}
