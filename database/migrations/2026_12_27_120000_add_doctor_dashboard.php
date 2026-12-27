<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Doctor menu (doctor.visits.*) renders the "doctor" dashboard, which requires a dashboards row
 * with code "doctor" assigned to the user. No seeder created it, so Doctor menu pages returned 403.
 * Creates the dashboard if missing and assigns it (not as default) to users linked to an active doctor.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dashboards') || !Schema::hasTable('dashboard_user')) return;

        $now = now();
        $id = DB::table('dashboards')->where('code', 'doctor')->value('id');
        if (!$id) {
            $id = DB::table('dashboards')->insertGetId([
                'name' => 'Doctor Dashboard', 'code' => 'doctor', 'route_name' => 'dashboards.doctor',
                'icon' => 'stethoscope', 'description' => 'Doctor visit queue and consultations',
                'sort_order' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        if (!Schema::hasTable('doctors')) return;
        $users = DB::table('users')
            ->join('doctors', 'doctors.employee_id', '=', 'users.employee_id')
            ->where('doctors.is_active', true)
            ->whereNotExists(fn ($q) => $q->from('dashboard_user')->whereColumn('dashboard_user.user_id', 'users.id')->where('dashboard_user.dashboard_id', $id))
            ->pluck('users.id');
        foreach ($users as $userId) {
            DB::table('dashboard_user')->insert(['user_id' => $userId, 'dashboard_id' => $id, 'is_default' => false,
                'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // Data fix only; the dashboard and its assignments are kept.
    }
};
