<?php

namespace Database\Seeders;

use App\Models\{Menu, Permission, Submenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ClinicalMastersMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::firstOrCreate(['name'=>'Management'], ['icon'=>'settings', 'sort_order'=>5, 'is_active'=>true]);
            $submenu = Submenu::firstOrCreate(['route_name'=>'management.clinical-masters.index'],
                ['menu_id'=>$menu->id, 'name'=>'Clinical Masters', 'icon'=>'clipboard-list', 'sort_order'=>30, 'is_active'=>true]);
            // Inherit only existing management-master grants. Preserve customized restrictions on rerun.
            Permission::whereHas('submenu', fn ($q) => $q->where('route_name','departments.index'))
                ->each(function ($source) use ($submenu) {
                    Permission::firstOrCreate(['group_id'=>$source->group_id,'submenu_id'=>$submenu->id],
                        $source->only(['can_view','can_create','can_edit','can_delete']));
                });
            $clinical = Menu::firstOrCreate(['name'=>'Clinical'], ['icon'=>'stethoscope','sort_order'=>7,'is_active'=>true]);
            foreach (\App\Models\ClinicalTerm::masterKinds() as $kind=>$label) {
                $entry = Submenu::firstOrCreate(['route_name'=>'clinical.masters.'.$kind],
                    ['menu_id'=>$clinical->id,'name'=>$label,'icon'=>'clipboard-list','sort_order'=>40 + array_search($kind,array_keys(\App\Models\ClinicalTerm::masterKinds())),'is_active'=>true]);
                Permission::where('submenu_id',$submenu->id)->each(function ($source) use ($entry) {
                    Permission::firstOrCreate(['group_id'=>$source->group_id,'submenu_id'=>$entry->id],
                        $source->only(['can_view','can_create','can_edit','can_delete']));
                });
            }
            $submenu->update(['is_active'=>false]);
        });
    }
}
