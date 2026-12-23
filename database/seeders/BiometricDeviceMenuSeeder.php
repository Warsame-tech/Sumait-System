<?php

namespace Database\Seeders;

use App\Models\Submenu;
use App\Models\Permission;
use Illuminate\Database\Seeder;

class BiometricDeviceMenuSeeder extends Seeder
{
    public function run(): void
    {
        $hr = Submenu::where('route_name', 'employees.index')->firstOrFail();
        $devices = Submenu::firstOrCreate(['route_name' => 'hr.biometric-devices.index'], [
            'menu_id' => $hr->menu_id, 'name' => 'Biometric Devices', 'icon' => 'fingerprint',
            'description' => 'Device registration and raw attendance reception',
            'sort_order' => $hr->sort_order + 2, 'is_active' => true,
        ]);
        // Make the submenu visible to the existing system administrator only.
        // Other groups require an explicit grant through Group Permissions.
        Permission::where('submenu_id', $hr->id)->where('can_view', true)
            ->whereHas('group', fn ($q) => $q->where('name', 'Super Administrator')->where('is_active', true))
            ->each(function (Permission $existing) use ($devices) {
                Permission::firstOrCreate(['group_id' => $existing->group_id, 'submenu_id' => $devices->id], [
                    'can_view' => true,
                    'can_create' => $existing->can_create,
                    'can_edit' => $existing->can_edit,
                ]);
            });
    }
}
