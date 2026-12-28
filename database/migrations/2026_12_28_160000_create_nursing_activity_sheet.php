<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Nursing Daily Activity Sheet: up to four timed readings per day for each vital
 * (temperature, heart rate, respiratory rate, blood pressure, SpO2, CVP).
 * The menu entry sits after Service Requests and inherits the Patient Charts grants.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('nursing_activity_readings')) {
            Schema::create('nursing_activity_readings', function (Blueprint $t) {
                $t->id(); $t->foreignId('inpatient_admission_id')->constrained()->restrictOnDelete();
                $t->date('sheet_date'); $t->string('parameter', 30); $t->unsignedTinyInteger('slot');
                $t->string('reading_time', 5); $t->decimal('value', 8, 2); $t->decimal('value_max', 8, 2)->nullable();
                $t->foreignId('recorded_by')->constrained('users')->restrictOnDelete(); $t->timestamps();
                $t->unique(['inpatient_admission_id', 'sheet_date', 'parameter', 'slot'], 'nursing_activity_unique_slot');
            });
        }
        $menu = DB::table('menus')->where('name', 'Nursing')->value('id');
        if (!$menu) return;
        $id = DB::table('submenus')->where('route_name', 'nursing.activity.index')->value('id') ?? DB::table('submenus')->insertGetId([
            'menu_id' => $menu, 'name' => 'Daily Activity Sheet', 'route_name' => 'nursing.activity.index', 'icon' => 'heart-pulse',
            'sort_order' => 35, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $source = DB::table('submenus')->where('route_name', 'nursing.chart.index')->value('id');
        foreach ($source ? DB::table('permissions')->where('submenu_id', $source)->get() : [] as $grant) {
            if (DB::table('permissions')->where('group_id', $grant->group_id)->where('submenu_id', $id)->exists()) continue;
            DB::table('permissions')->insert(['group_id' => $grant->group_id, 'submenu_id' => $id,
                'can_view' => $grant->can_view, 'can_create' => $grant->can_create, 'can_edit' => $grant->can_edit, 'can_delete' => false,
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $ids = DB::table('submenus')->where('route_name', 'nursing.activity.index')->pluck('id');
        DB::table('permissions')->whereIn('submenu_id', $ids)->delete();
        DB::table('submenus')->whereIn('id', $ids)->delete();
        Schema::dropIfExists('nursing_activity_readings');
    }
};
