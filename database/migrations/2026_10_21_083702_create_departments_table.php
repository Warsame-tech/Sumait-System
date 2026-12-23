<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();

            $table->string('name', 150)->unique();
            $table->string('code', 30)->unique();

            $table->enum('department_type', [
                'clinical',
                'diagnostic',
                'administrative',
                'support'
            ]);

            $table->boolean('has_consultation')->default(false);
            $table->boolean('has_admission')->default(false);

            $table->text('description')->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('departments');
    }
};
