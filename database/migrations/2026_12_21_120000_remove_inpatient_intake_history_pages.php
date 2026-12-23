<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $retired = DB::table('submenus')->whereIn('route_name', ['inpatient.requests.index', 'inpatient.admissions.index'])->get();
            $current = DB::table('submenus')->where('route_name', 'inpatient.current.index')->first();
            $requests = $retired->firstWhere('route_name', 'inpatient.requests.index');
            $permissions = DB::table('permissions')->whereIn('submenu_id', $retired->pluck('id')->all())->get();
            $backup = storage_path('app/inpatient-pages-removal-metadata.json');
            if (! app()->runningUnitTests() && ! file_exists($backup) && $retired->isNotEmpty()) {
                $data = ['submenus' => $retired, 'permissions' => $permissions, 'current_permissions' => $current ? DB::table('permissions')->where('submenu_id', $current->id)->get() : []];
                if (file_put_contents($backup, json_encode($data, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)) === false) {
                    throw new RuntimeException('Cannot archive existing menu permissions; removal stopped.');
                }
            }
            if ($requests && $current) {
                foreach ($permissions->where('submenu_id', $requests->id) as $permission) {
                    // Move the existing intake ability; do not grant view/edit or other abilities.
                    DB::table('permissions')->where('submenu_id', $current->id)->where('group_id', $permission->group_id)
                        ->update(['can_create' => (bool) $permission->can_view && (bool) $permission->can_create]);
                }
            }
            DB::table('permissions')->whereIn('submenu_id', $retired->pluck('id')->all())->delete();
            DB::table('submenus')->whereIn('id', $retired->pluck('id')->all())->delete();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Restore the archived menu metadata together with the previous application code; no clinical tables were removed.');
    }
};
