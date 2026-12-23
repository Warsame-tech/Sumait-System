<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inpatient_admissions', function (Blueprint $table) {
            $table->decimal('deposit_amount', 12, 2)->default(0);
            $table->foreignId('deposit_journal_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->json('deposit_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inpatient_admissions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('deposit_journal_id');
            $table->dropColumn(['deposit_amount', 'deposit_snapshot']);
        });
    }
};
