<?php
namespace Database\Seeders;
use App\Models\{Menu,Submenu,Permission};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class DoctorVisitsMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function(){
            $menu=Menu::firstOrCreate(['name'=>'Doctor'],['icon'=>'stethoscope','sort_order'=>1,'is_active'=>true,'is_auto_open'=>false]);
            foreach(['total'=>'Visit Total','pending'=>'Visit Pending','finalized'=>'Visit Finalized','in_progress'=>'Doctor Visit'] as $category=>$name){
                $submenu=Submenu::firstOrCreate(['route_name'=>'doctor.visits.'.$category],['menu_id'=>$menu->id,'name'=>$name,'icon'=>match($category){'total'=>'users','pending'=>'clock-3','finalized'=>'check-circle-2',default=>'stethoscope'},'sort_order'=>array_search($category,['total','pending','finalized','in_progress'])+1,'is_active'=>true]);
                // Reuse existing clinical viewing grants; no additional clinical access is introduced.
                Permission::whereHas('submenu',fn($q)=>$q->where('route_name','clinical.doctor-consultations.index'))->where('can_view',true)->each(function($source)use($submenu){
                    Permission::firstOrCreate(['group_id'=>$source->group_id,'submenu_id'=>$submenu->id],['can_view'=>true]);
                });
            }
        });
    }
}
