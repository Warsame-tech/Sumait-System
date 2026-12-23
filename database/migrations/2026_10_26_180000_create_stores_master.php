<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stores')) {
            return;
        }
        Schema::create('stores', function (Blueprint $t) {
            $t->id();
            $t->string('store_code', 50)->unique();
            $t->string('name', 180);
            $t->string('name_key', 180)->unique();
            $t->string('store_type', 30);
            $t->foreignId('department_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('responsible_employee_id')->nullable()->constrained('employees')->restrictOnDelete();
            $t->string('location', 255)->nullable();
            $t->text('description')->nullable();
            $t->boolean('is_default_receiving')->default(false);
            $t->boolean('is_active')->default(true);
            // NULLs permit many ordinary stores, but the unique generated key permits only one active default.
            $t->unsignedTinyInteger('active_default_key')->nullable()->virtualAs('CASE WHEN is_active = 1 AND is_default_receiving = 1 THEN 1 ELSE NULL END')->unique();
            $t->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['store_type', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stores');
    }
};
