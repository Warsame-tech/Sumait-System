<?php

namespace Database\Seeders;

use App\Models\{Menu,Submenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SupplierInvoiceMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function(){
            $menu=Menu::where('name','Procurement')->lockForUpdate()->firstOrFail();
            $submenu=Submenu::firstOrCreate(['route_name'=>'procurement.supplier-invoices.index'],['menu_id'=>$menu->id,'name'=>'Suplier Invoices','icon'=>'file-check-2','is_active'=>true,'sort_order'=>(int)$menu->submenus()->max('sort_order')+1]);
            $submenu->update(['menu_id'=>$menu->id,'name'=>'Suplier Invoices','is_active'=>true]);
            // Existing group permissions and financial mappings are intentionally
            // unchanged. Assign invoice abilities in the normal group editor.
        });
    }
}
