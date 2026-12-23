<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lab_reference_ranges', function (Blueprint $table) {
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('approval_source', 500)->nullable();
            $table->string('approval_source_version', 100)->nullable();
            $table->char('approved_definition_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        // Keep recorded clinical approval evidence on rollback.
    }
};
