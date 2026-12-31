<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Radiology menu: the imaging workflow for every radiology order (OPD and IPD).
 * Confirm Request → Report Entry → Approve Report → Print Diagnostic Report,
 * plus Cancel Diagnostic Request and Discharge Approval From Radiology.
 * Charges stay in OPD Billing / IPD Billing (they post to accounting); this workflow moves no money.
 */
return new class extends Migration
{
    private const SUBMENUS = [
        ['Confirm Request', 'radiology.confirm', 'clipboard-check', 10],
        ['Report Entry', 'radiology.entry', 'file-pen-line', 20],
        ['Approve Report', 'radiology.approve', 'badge-check', 30],
        ['Print Diagnostic Report', 'radiology.print', 'printer', 40],
        ['Cancel Diagnostic Request', 'radiology.cancel', 'circle-x', 50],
        ['Discharge Approval From Radiology', 'radiology.discharge', 'door-open', 60],
    ];

    public function up(): void
    {
        // One row per radiology order: where it is in the radiology workflow.
        Schema::create('radiology_order_tracks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('clinical_order_id')->unique()->constrained()->restrictOnDelete();
            $t->string('stage', 20)->default('initial'); // initial, confirmed, resulted, approved, cancelled
            $t->string('diagnostic_no', 30)->nullable()->unique();
            $t->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('confirmed_at')->nullable();
            $t->longText('report')->nullable();
            $t->foreignId('result_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('result_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->text('cancel_reason')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('cancelled_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->index('stage');
        });
        // Radiology clearance for an inpatient the doctor or nurse has sent a Discharge Intimation for.
        Schema::create('radiology_discharge_clearances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inpatient_admission_id')->constrained()->restrictOnDelete();
            $t->string('status', 20); // approved, cancelled
            $t->text('note')->nullable();
            $t->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['inpatient_admission_id', 'id']);
        });

        $now = now();
        // Radiology menu, after Pathology.
        $menu = DB::table('menus')->where('name', 'Radiology')->value('id')
            ?? DB::table('menus')->insertGetId(['name' => 'Radiology', 'icon' => 'scan-line', 'sort_order' => 36, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $groups = DB::table('groups')->whereIn('name', ['Super Administrator', 'Radiology Technician'])->pluck('id', 'name');
        foreach (self::SUBMENUS as [$name, $route, $icon, $sort]) {
            $submenu = DB::table('submenus')->where('route_name', $route)->value('id')
                ?? DB::table('submenus')->insertGetId(['menu_id' => $menu, 'name' => $name, 'route_name' => $route, 'icon' => $icon, 'sort_order' => $sort, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($groups as $group) {
                if (DB::table('permissions')->where(['group_id' => $group, 'submenu_id' => $submenu])->exists()) continue;
                DB::table('permissions')->insert(['group_id' => $group, 'submenu_id' => $submenu, 'can_view' => true, 'can_create' => true, 'can_edit' => true,
                    'can_delete' => false, 'can_approve' => true, 'can_verify' => false, 'can_post' => false, 'can_reverse' => false, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        $ids = DB::table('submenus')->whereIn('route_name', array_column(self::SUBMENUS, 1))->pluck('id');
        DB::table('permissions')->whereIn('submenu_id', $ids)->delete();
        DB::table('submenus')->whereIn('id', $ids)->delete();
        $menu = DB::table('menus')->where('name', 'Radiology')->value('id');
        if ($menu && !DB::table('submenus')->where('menu_id', $menu)->exists()) DB::table('menus')->whereKey($menu)->delete();
        Schema::dropIfExists('radiology_discharge_clearances');
        Schema::dropIfExists('radiology_order_tracks');
    }
};
