<?php
namespace Database\Seeders;

use App\Models\{Dashboard, Group, Menu, Permission, Submenu};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NursingMenuSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $menu = Menu::firstOrCreate(['name' => 'Nursing'], ['icon' => 'heart-pulse', 'sort_order' => 37, 'is_active' => true]);
            $ids = Dashboard::whereIn('code', ['administration', 'clinical'])->pluck('id')->all();
            $menu->dashboards()->syncWithoutDetaching(array_fill_keys($ids, ['sort_order' => 37]));
            $sorts = ['dashboard' => 10, 'chart' => 20, 'requests' => 30, 'activity' => 35, 'access' => 40];
            foreach (['dashboard' => 'Nursing Dashboard', 'chart' => 'Patient Charts', 'requests' => 'Service Requests', 'activity' => 'Daily Activity Sheet', 'access' => 'Room Access'] as $key => $name) {
                $sub = Submenu::firstOrCreate(['route_name' => 'nursing.'.$key.'.index'], ['menu_id' => $menu->id, 'name' => $name, 'icon' => 'heart-pulse', 'sort_order' => $sorts[$key], 'is_active' => true]);
                Group::where('name', 'Super Administrator')->where('is_active', true)->each(fn ($g) => Permission::firstOrCreate(['group_id' => $g->id, 'submenu_id' => $sub->id],
                    ['can_view' => true, 'can_create' => in_array($key, ['chart', 'requests', 'activity']), 'can_edit' => in_array($key, ['chart', 'access', 'activity']), 'can_approve' => $key === 'requests']));
            }
        });
    }
}
