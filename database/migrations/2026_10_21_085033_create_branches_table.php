<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();

            $table->string('name', 150);
            $table->string('code', 30)->unique();

            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();

            $table->string('address', 255)->nullable();
            $table->string('city', 100)->nullable();

            $table->text('description')->nullable();

            $table->boolean('is_main_branch')->default(false);
            $table->boolean('is_active')->default(true);

            $table->unsignedInteger('sort_order')->default(0);

            $table->timestamps();

            $table->index('name');
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branches');
    }
};
