<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DoctorMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $employees = Submenu::query()->where('route_name', 'employees.index')->firstOrFail();

            $doctors = Submenu::query()->firstOrCreate(
                ['route_name' => 'doctors.index'],
                [
                    'menu_id' => $employees->menu_id,
                    'name' => 'Doctors Management',
                    'icon' => 'stethoscope',
                    'description' => 'Manage consultation doctors and consultation fees',
                    'sort_order' => $employees->sort_order + 1,
                    'is_active' => true,
                ]
            );

            // Initialize access from the existing HR permissions without overwriting custom grants.
            Permission::query()->where('submenu_id', $employees->id)
                ->each(function (Permission $permission) use ($doctors) {
                    Permission::query()->firstOrCreate(
                        ['group_id' => $permission->group_id, 'submenu_id' => $doctors->id],
                        [
                            'can_view' => $permission->can_view,
                            'can_create' => $permission->can_create,
                            'can_edit' => $permission->can_edit,
                        ]
                    );
                });
        });
    }
}
