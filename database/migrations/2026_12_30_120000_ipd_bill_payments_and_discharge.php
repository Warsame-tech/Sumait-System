<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IPD Billing (step 2): payments and refunds on the bill, and Discharge Approval.
 * - A payment is held as a patient advance (Dr receipt account / Cr Patient Advances and Deposits).
 * - Discharge Approval posts the hospital charges (Dr advances + Dr inpatient discounts / Cr revenue),
 *   locks the bill and discharges the patient.
 * IPD Billing permissions: can_post = take payments and refunds, can_approve = Discharge Approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ipd_bill_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('request_key')->unique();
            $table->foreignId('inpatient_admission_id')->constrained();
            $table->string('kind', 10); // payment | refund
            $table->decimal('amount', 12, 2);
            $table->foreignId('receipt_account_id')->constrained('accounts');
            $table->string('reference', 150)->nullable();
            $table->foreignId('journal_entry_id')->nullable()->unique()->constrained('journal_entries');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->index(['inpatient_admission_id', 'kind']);
        });
        Schema::table('ipd_bills', function (Blueprint $table) {
            $table->string('status', 20)->default('open')->after('version'); // open | finalized
            $table->timestamp('finalized_at')->nullable()->after('discount_reason');
            $table->foreignId('finalized_by')->nullable()->after('finalized_at')->constrained('users');
            $table->foreignId('final_journal_id')->nullable()->unique()->after('finalized_by')->constrained('journal_entries');
            $table->json('final_snapshot')->nullable()->after('final_journal_id');
        });

        // Receptionists take IPD payments and approve the discharge; the Super Administrator can too.
        $submenu = DB::table('submenus')->where('route_name', 'inpatient.billing.index')->value('id');
        if (!$submenu) return;
        foreach (['Super Administrator', 'Receptionist'] as $group) {
            $id = DB::table('groups')->where('name', $group)->value('id');
            if ($id) DB::table('permissions')->where(['group_id' => $id, 'submenu_id' => $submenu])->update(['can_post' => true, 'can_approve' => true, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $submenu = DB::table('submenus')->where('route_name', 'inpatient.billing.index')->value('id');
        $reception = DB::table('groups')->where('name', 'Receptionist')->value('id');
        if ($submenu) DB::table('permissions')->where('submenu_id', $submenu)->update(['can_post' => false]);
        if ($submenu && $reception) DB::table('permissions')->where(['group_id' => $reception, 'submenu_id' => $submenu])->update(['can_approve' => false]);
        Schema::table('ipd_bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('final_journal_id');
            $table->dropConstrainedForeignId('finalized_by');
            $table->dropColumn(['status', 'finalized_at', 'final_snapshot']);
        });
        Schema::dropIfExists('ipd_bill_payments');
    }
};
