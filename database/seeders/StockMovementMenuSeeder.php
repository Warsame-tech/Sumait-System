<?php

namespace Database\Seeders;

use App\Models\{Group, Menu, Permission, Submenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StockMovementMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::where('name','Procurement')->lockForUpdate()->firstOrFail();
            $old = Submenu::where('route_name','procurement.inventory.index')->first();
            $current = Submenu::where('route_name','procurement.stock-movements.index')->first();
            if ($old && $current && $old->id !== $current->id) {
                foreach (Permission::where('submenu_id',$current->id)->get() as $permission) {
                    $target = Permission::firstOrNew(['submenu_id'=>$old->id,'group_id'=>$permission->group_id]);
                    foreach (\App\Services\PermissionService::FIELDS as $field) { $target->$field = (bool) $target->$field || (bool) $permission->$field; }
                    $target->save();
                }
                Permission::where('submenu_id',$current->id)->delete();
                $current->delete();
                $current = null;
            }
            $sub = $old ?? $current;
            if (! $sub) {
                $sub = Submenu::create(['menu_id'=>$menu->id,'route_name'=>'procurement.stock-movements.index','name'=>'Stock Movement','icon'=>'chart-no-axes-combined','is_active'=>true,'sort_order'=>(int) $menu->submenus()->max('sort_order')+1]);
                Group::where('name','Super Administrator')->where('is_active',true)->each(fn ($g)=>Permission::firstOrCreate(['group_id'=>$g->id,'submenu_id'=>$sub->id],['can_view'=>true]));
            } else {
                // Rename in place: existing group grants and store restrictions remain intact.
                $sub->update(['name'=>'Stock Movement','route_name'=>'procurement.stock-movements.index','icon'=>'chart-no-axes-combined']);
            }
        });
    }
}
