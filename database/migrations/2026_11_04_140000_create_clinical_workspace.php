<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('clinical_notes', function (Blueprint $t) {
            $t->id(); $t->foreignId('consultation_id')->unique()->constrained()->restrictOnDelete();
            $t->json('document'); $t->unsignedInteger('version')->default(1);
            $t->timestamp('finalized_at')->nullable(); $t->foreignId('finalized_by')->nullable()->constrained('users');
            $t->foreignId('updated_by')->constrained('users'); $t->timestamps();
        });
        Schema::create('clinical_revisions', function (Blueprint $t) {
            $t->id(); $t->foreignId('consultation_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained(); $t->string('action', 30); $t->text('reason')->nullable();
            $t->json('before_document')->nullable(); $t->json('after_document'); $t->timestamp('created_at');
        });
        Schema::create('clinical_terms', function (Blueprint $t) {
            $t->id(); $t->string('kind', 20); $t->string('name', 180); $t->string('code', 30)->nullable();
            $t->string('name_key', 180); $t->boolean('is_active')->default(true);
            $t->foreignId('created_by')->constrained('users'); $t->timestamps(); $t->unique(['kind', 'name_key']);
        });
        Schema::create('clinical_orders', function (Blueprint $t) {
            $t->id(); $t->foreignId('consultation_id')->constrained()->restrictOnDelete();
            $t->foreignId('patient_id')->constrained(); $t->foreignId('doctor_id')->constrained();
            $t->string('kind', 20); $t->string('reference')->nullable()->unique();
            $t->string('selection_key', 80); $t->json('details'); $t->string('status', 30)->default('pending');
            $t->text('result')->nullable(); $t->foreignId('submitted_by')->constrained('users');
            $t->foreignId('completed_by')->nullable()->constrained('users'); $t->timestamp('completed_at')->nullable();
            $t->unsignedInteger('version')->default(1); $t->timestamps();
            $t->unique(['consultation_id', 'kind', 'selection_key']); $t->index(['kind', 'status']);
        });
    }
    public function down(): void
    {
        foreach (['clinical_notes','clinical_revisions','clinical_terms','clinical_orders'] as $table) {
            if (Schema::hasTable($table) && \Illuminate\Support\Facades\DB::table($table)->exists()) {
                throw new RuntimeException('Clinical history exists. Back up and review before removing clinical tables.');
            }
        }
        Schema::dropIfExists('clinical_orders'); Schema::dropIfExists('clinical_terms');
        Schema::dropIfExists('clinical_revisions'); Schema::dropIfExists('clinical_notes');
    }
};
