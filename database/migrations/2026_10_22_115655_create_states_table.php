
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
        Schema::create('states', function (Blueprint $table) {

            // Primary key
            $table->id();

            // State or administrative region name
            $table->string('name', 150)->unique();

            // Optional short code
            $table->string('code', 20)
                ->nullable()
                ->unique();

            // Record status
            $table->boolean('is_active')
                ->default(true)
                ->index();

            // Created and updated timestamps
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('states');
    }
};
