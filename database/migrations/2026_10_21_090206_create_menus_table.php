<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menus', function (Blueprint $table) {
            $table->id();

            // Menu Information
            $table->string('name', 100)->unique();
            $table->string('icon', 100)->nullable();
            $table->text('description')->nullable();

            // Display Configuration
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);

            // Timestamps
            $table->timestamps();

            // Sidebar Performance
            $table->index([
                'is_active',
                'sort_order',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menus');
    }
};
