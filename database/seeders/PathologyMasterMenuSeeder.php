<?php

namespace Database\Seeders;

use App\Models\{Group, Menu, Permission, Submenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PathologyMasterMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $clinical = Menu::where('name', 'Clinical')->lockForUpdate()->firstOrFail();
            $submenu = Submenu::firstOrCreate(['route_name' => 'pathology-master.index'], [
                'menu_id' => $clinical->id, 'name' => 'Pathology Master', 'icon' => 'flask-conical',
                'description' => 'Laboratory master configuration, reference ranges, and microbiology settings',
                'sort_order' => (int) $clinical->submenus()->max('sort_order') + 1, 'is_active' => true,
            ]);
            if ($submenu->menu_id !== $clinical->id) $submenu->update(['menu_id' => $clinical->id]);
            Group::where('name', 'Super Administrator')->where('is_active', true)->each(function (Group $group) use ($submenu) {
                Permission::firstOrCreate(['group_id' => $group->id, 'submenu_id' => $submenu->id], [
                    'can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_approve' => true,
                ]);
            });
        });
    }
}
