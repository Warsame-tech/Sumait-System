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
        Schema::create('cities', function (Blueprint $table) {

            // Unique city ID
            $table->id();

            // Parent state / region
            $table->foreignId('state_id')
                ->constrained('states')
                ->restrictOnDelete();

            // City or district name
            $table->string('name', 150);

            // Optional city code
            $table->string('code', 20)->nullable();

            // Active / Inactive
            $table->boolean('is_active')
                ->default(true)
                ->index();

            // Creation and update dates
            $table->timestamps();

            // Same city name cannot appear twice in one state.
            $table->unique(
                ['state_id', 'name'],
                'cities_state_name_unique'
            );

            // Code must be unique within the same state.
            $table->unique(
                ['state_id', 'code'],
                'cities_state_code_unique'
            );

            // Improve dependent city dropdown performance.
            $table->index(
                ['state_id', 'is_active'],
                'cities_state_active_index'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cities');
    }
};
