
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('dashboard_menu', function (Blueprint $table) {

            $table->id();

            // Dashboard Relationship
            $table->foreignId('dashboard_id')
                ->constrained('dashboards')
                ->cascadeOnDelete();

            // Menu Relationship
            $table->foreignId('menu_id')
                ->constrained('menus')
                ->restrictOnDelete();

            // Display Order Within Dashboard
            $table->unsignedInteger('sort_order')
                ->default(0);

            // Timestamps
            $table->timestamps();

            // Prevent duplicate menu assignments
            $table->unique(
                ['dashboard_id', 'menu_id'],
                'dashboard_menu_unique'
            );

            // Efficient menu lookup
            $table->index([
                'dashboard_id',
                'sort_order'
            ]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dashboard_menu');
    }
};
