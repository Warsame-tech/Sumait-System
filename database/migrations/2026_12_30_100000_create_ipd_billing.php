<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IPD Billing (step 1): a working bill per admission. Charges are read live from the bed stay, the
 * admission's service orders and pharmacy sales; this stores only what billing adds: discounts and
 * extra services. Final payment, accounting and discharge approval come in step 2.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ipd_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inpatient_admission_id')->unique()->constrained();
            $table->unsignedInteger('version')->default(0);
            $table->string('discount_reason', 500)->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();
        });
        Schema::create('ipd_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ipd_bill_id')->constrained()->cascadeOnDelete();
            // bed:{assignment}, order:{clinical order} for discounts on charges; manual:{uuid} for added services.
            $table->string('line_key', 60);
            $table->string('category', 30);
            $table->boolean('manual')->default(false);
            $table->unsignedBigInteger('service_id')->nullable();
            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('discount_amount', 12, 2)->default(0);
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->unique(['ipd_bill_id', 'line_key']);
        });

        // Inpatient → IPD Billing: reception prepares bills; the Super Administrator also approves.
        $menu = DB::table('menus')->where('name', 'Inpatient')->value('id');
        if (!$menu) return;
        $now = now();
        $submenu = DB::table('submenus')->where('route_name', 'inpatient.billing.index')->value('id')
            ?? DB::table('submenus')->insertGetId(['menu_id' => $menu, 'name' => 'IPD Billing', 'route_name' => 'inpatient.billing.index', 'icon' => 'receipt',
                'sort_order' => 50, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $grant = function (string $group, array $flags) use ($submenu, $now) {
            $id = DB::table('groups')->where('name', $group)->value('id');
            if (!$id || DB::table('permissions')->where(['group_id' => $id, 'submenu_id' => $submenu])->exists()) return;
            DB::table('permissions')->insert(array_merge(['can_view' => false, 'can_create' => false, 'can_edit' => false, 'can_delete' => false, 'can_approve' => false,
                'can_verify' => false, 'can_post' => false, 'can_reverse' => false], $flags, ['group_id' => $id, 'submenu_id' => $submenu, 'created_at' => $now, 'updated_at' => $now]));
        };
        $grant('Super Administrator', ['can_view' => true, 'can_create' => true, 'can_edit' => true, 'can_approve' => true]);
        $grant('Receptionist', ['can_view' => true, 'can_create' => true, 'can_edit' => true]);
    }

    public function down(): void
    {
        $submenu = DB::table('submenus')->where('route_name', 'inpatient.billing.index')->value('id');
        if ($submenu) {
            DB::table('permissions')->where('submenu_id', $submenu)->delete();
            DB::table('submenus')->whereKey($submenu)->delete();
        }
        Schema::dropIfExists('ipd_bill_lines');
        Schema::dropIfExists('ipd_bills');
    }
};
