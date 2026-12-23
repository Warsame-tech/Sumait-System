<?php
namespace Database\Seeders;
use App\Models\{Menu,Submenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
class SupplierPaymentMenuSeeder extends Seeder {
 public function run(): void {DB::transaction(function(){
  $menu=Menu::where('name','Procurement')->lockForUpdate()->firstOrFail();
  $submenu=Submenu::firstOrCreate(['route_name'=>'procurement.supplier-payments.index'],['menu_id'=>$menu->id,'name'=>'Supplier Payments','icon'=>'banknote','is_active'=>true,'sort_order'=>(int)$menu->submenus()->max('sort_order')+1]);
  $submenu->update(['menu_id'=>$menu->id,'name'=>'Supplier Payments','icon'=>'banknote','is_active'=>true]);
  // Existing financial mappings and permission grants are managed by the hospital.
 });}
}
