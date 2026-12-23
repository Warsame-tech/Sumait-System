<?php
namespace Database\Seeders;
use App\Models\{Menu,Submenu,Group,Permission};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class ProcurementReportsMenuSeeder extends Seeder {
 public function run(): void {DB::transaction(function(){
  $menu=Menu::firstOrCreate(['name'=>'Reports'],['icon'=>'chart-column','description'=>'Hospital reporting directory','sort_order'=>(int)Menu::max('sort_order')+1,'is_active'=>true]);
  $menu->update(['icon'=>'chart-column']);
  $submenu=Submenu::firstOrCreate(['route_name'=>'reports.procurement.index'],['menu_id'=>$menu->id,'name'=>'Procurement Reports','icon'=>'clipboard-list','sort_order'=>1,'is_active'=>true]);
  $submenu->update(['menu_id'=>$menu->id,'name'=>'Procurement Reports','icon'=>'clipboard-list']);
  // Explicit reporting administration only. Other reporting groups use Group Permissions.
  foreach(Group::where('name','Super Administrator')->where('is_active',true)->get() as $group)Permission::firstOrCreate(['group_id'=>$group->id,'submenu_id'=>$submenu->id],['can_view'=>true]);
 });}
}
