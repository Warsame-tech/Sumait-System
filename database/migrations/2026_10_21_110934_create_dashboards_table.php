<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboards', function (Blueprint $table) {

            $table->id();

            // Dashboard Information
            $table->string('name', 100);

            $table->string('code', 50)->unique();

            $table->string('route_name', 150)->unique();

            $table->string('icon', 100)->nullable();

            $table->text('description')->nullable();

            // Display Configuration
            $table->unsignedInteger('sort_order')->default(0);

            $table->boolean('is_active')->default(true);

            // Timestamps
            $table->timestamps();

            // Performance
            $table->index([
                'is_active',
                'sort_order',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboards');
    }
};
