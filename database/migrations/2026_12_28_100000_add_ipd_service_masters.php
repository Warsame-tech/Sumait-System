<?php

use App\Models\ClinicalTerm;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Inpatient service masters (Bed Procedure, OT Procedure, IPD Package, Other Charges, Doctor Visit)
 * reuse clinical_terms with a list price, and get Clinical menu entries that inherit the access
 * groups already have on the existing clinical masters.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('clinical_terms', 'price')) {
            Schema::table('clinical_terms', fn (Blueprint $table) => $table->decimal('price', 14, 2)->nullable()->after('category'));
        }
        $clinical = DB::table('menus')->where('name', 'Clinical')->value('id');
        if (!$clinical) return;
        $source = DB::table('submenus')->where('route_name', 'clinical.masters.symptom')->value('id');
        $sort = 40 + count(ClinicalTerm::KINDS); // same ordering ClinicalMastersMenuSeeder uses
        foreach (ClinicalTerm::SERVICE_KINDS as $kind => $label) {
            $route = 'clinical.masters.'.$kind;
            $id = DB::table('submenus')->where('route_name', $route)->value('id') ?? DB::table('submenus')->insertGetId([
                'menu_id' => $clinical, 'name' => $label, 'route_name' => $route, 'icon' => 'clipboard-list',
                'sort_order' => $sort, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $sort++;
            if (!$source) continue;
            foreach (DB::table('permissions')->where('submenu_id', $source)->get() as $grant) {
                if (DB::table('permissions')->where('group_id', $grant->group_id)->where('submenu_id', $id)->exists()) continue;
                DB::table('permissions')->insert(['group_id' => $grant->group_id, 'submenu_id' => $id,
                    'can_view' => $grant->can_view, 'can_create' => $grant->can_create, 'can_edit' => $grant->can_edit, 'can_delete' => $grant->can_delete,
                    'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('submenus')->whereIn('route_name', array_map(fn ($k) => 'clinical.masters.'.$k, array_keys(ClinicalTerm::SERVICE_KINDS)))->pluck('id');
        DB::table('permissions')->whereIn('submenu_id', $ids)->delete();
        DB::table('submenus')->whereIn('id', $ids)->delete();
        if (Schema::hasColumn('clinical_terms', 'price')) {
            Schema::table('clinical_terms', fn (Blueprint $table) => $table->dropColumn('price'));
        }
    }
};
