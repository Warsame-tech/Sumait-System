<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pathology menu: the laboratory workflow for every laboratory order (OPD and IPD).
 * Sample Collection → Accept / Reject Sample → Result Entry → Approve Result → Print Lab Report,
 * plus Cancel Lab Request, Discharge Approval From Lab and the Sample Type / Injection / Container masters.
 * Sample types are the existing lab_samples master (also used by Pathology Master → Tests).
 */
return new class extends Migration
{
    private const SUBMENUS = [
        ['Sample Collection', 'pathology.collection', 'test-tube', 10],
        ['Accept / Reject Sample', 'pathology.accept', 'circle-check', 20],
        ['Result Entry', 'pathology.results', 'microscope', 30],
        ['Approve Result', 'pathology.approve', 'badge-check', 40],
        ['Print Lab Report', 'pathology.reports', 'printer', 50],
        ['Cancel Lab Request', 'pathology.cancel', 'circle-x', 60],
        ['Discharge Approval From Lab', 'pathology.discharge', 'door-open', 70],
        ['Sample Types', 'pathology.masters.sample_type', 'droplet', 80],
        ['Injections', 'pathology.masters.injection', 'syringe', 81],
        ['Containers', 'pathology.masters.container', 'package', 82],
    ];

    public function up(): void
    {
        foreach (['lab_injections', 'lab_containers'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id();
                $t->string('name', 100)->unique();
                $t->text('description')->nullable();
                $t->boolean('is_active')->default(true);
                $t->timestamps();
            });
        }
        // One row per laboratory order: where it is in the laboratory workflow.
        Schema::create('lab_order_tracks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('clinical_order_id')->unique()->constrained()->restrictOnDelete();
            $t->string('stage', 20)->default('pending'); // pending, collected, accepted, rejected, resulted, approved, cancelled
            $t->string('sample_no', 30)->nullable()->index();
            $t->foreignId('lab_sample_id')->nullable()->constrained('lab_samples')->restrictOnDelete();
            $t->string('sample_size', 50)->nullable();
            $t->foreignId('lab_injection_id')->nullable()->constrained('lab_injections')->restrictOnDelete();
            $t->foreignId('lab_container_id')->nullable()->constrained('lab_containers')->restrictOnDelete();
            $t->foreignId('collected_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('collected_at')->nullable();
            $t->foreignId('accepted_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('accepted_at')->nullable();
            $t->text('rejection_reason')->nullable();
            $t->foreignId('rejected_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('rejected_at')->nullable();
            $t->json('results')->nullable();
            $t->foreignId('result_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('result_at')->nullable();
            $t->text('doctor_advice')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->text('cancel_reason')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('cancelled_at')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
            $t->index('stage');
        });
        // Laboratory clearance for an inpatient the doctor or nurse has sent a Discharge Intimation for.
        Schema::create('lab_discharge_clearances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inpatient_admission_id')->constrained()->restrictOnDelete();
            $t->string('status', 20); // approved, cancelled
            $t->text('note')->nullable();
            $t->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['inpatient_admission_id', 'id']);
        });

        $now = now();
        foreach (['2 ml', '3 ml', '5 ml', '10 ml', '100 ml'] as $name) DB::table('lab_injections')->insert(['name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        foreach (['EDTA Tube (Purple)', 'Plain Tube (Red)', 'Citrate Tube (Blue)', 'Fluoride Tube (Grey)', 'Urine Container', 'Stool Container', 'Pus Container', 'Sputum Container', 'Swab Tube', 'Other Container'] as $name) {
            DB::table('lab_containers')->insert(['name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ([['BLOOD', 'Blood'], ['SWAB', 'Swab'], ['FLUID', 'Fluids'], ['TISSUE', 'Tissue']] as [$code, $name]) {
            if (!DB::table('lab_samples')->where('sample_code', $code)->orWhere('sample_name', $name)->exists()) {
                DB::table('lab_samples')->insert(['sample_code' => $code, 'sample_name' => $name, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }

        // Pathology menu, after Clinical.
        $menu = DB::table('menus')->where('name', 'Pathology')->value('id')
            ?? DB::table('menus')->insertGetId(['name' => 'Pathology', 'icon' => 'flask-conical', 'sort_order' => 35, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $groups = DB::table('groups')->whereIn('name', ['Super Administrator', 'Laboratory Technician'])->pluck('id', 'name');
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
        $menu = DB::table('menus')->where('name', 'Pathology')->value('id');
        if ($menu && !DB::table('submenus')->where('menu_id', $menu)->exists()) DB::table('menus')->whereKey($menu)->delete();
        Schema::dropIfExists('lab_discharge_clearances');
        Schema::dropIfExists('lab_order_tracks');
        Schema::dropIfExists('lab_containers');
        Schema::dropIfExists('lab_injections');
    }
};
