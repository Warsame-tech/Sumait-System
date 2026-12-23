<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submenus', function (Blueprint $table) {
            $table->id();

            // Parent Menu
            $table->foreignId('menu_id')
                ->constrained('menus')
                ->restrictOnDelete();

            // Submenu Information
            $table->string('name', 150);
            $table->string('route_name', 150)->unique();
            $table->string('icon', 100)->nullable();
            $table->text('description')->nullable();

            // Display Configuration
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);

            $table->timestamps();

            // Performance
            $table->index([
                'menu_id',
                'is_active',
                'sort_order',
            ]);

            // Avoid duplicate submenu names within one menu
            $table->unique(['menu_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submenus');
    }
};
