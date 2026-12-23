<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Submenu;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ConsultationPolicyMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = null;
            foreach (['Consultation', 'Clinical', 'OPD', 'Administration', 'Management'] as $name) {
                $menu = Menu::query()->where('name', $name)->first();
                if ($menu) {
                    break;
                }
            }
            if (!$menu) {
                throw new RuntimeException('Register an existing clinical or administration menu before adding consultation policies.');
            }

            $submenu = Submenu::query()->firstOrCreate(
                ['route_name' => 'consultation-policies.index'],
                [
                    'menu_id' => $menu->id,
                    'name' => 'Consultation Policies',
                    'icon' => 'clipboard-check',
                    'description' => 'Configure consultation follow-up eligibility and approvals',
                    'sort_order' => (int) $menu->submenus()->max('sort_order') + 1,
                    'is_active' => true,
                ]
            );

            // Policy administration is not inherited from reception or doctor permissions.
            Group::query()->where('name', 'Super Administrator')->each(function (Group $group) use ($submenu) {
                Permission::query()->firstOrCreate(
                    ['group_id' => $group->id, 'submenu_id' => $submenu->id],
                    ['can_view' => true, 'can_create' => true, 'can_edit' => true]
                );
            });
        });
    }
}
