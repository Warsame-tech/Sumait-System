<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_user', function (Blueprint $table) {

            $table->id();

            // User Relationship
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // Dashboard Relationship
            $table->foreignId('dashboard_id')
                ->constrained('dashboards')
                ->restrictOnDelete();

            // Preferred Dashboard
            $table->boolean('is_default')->default(false);

            // Timestamps
            $table->timestamps();

            // Prevent duplicate dashboards assignments
            $table->unique(
                ['user_id', 'dashboard_id'],
                'dashboard_user_unique'
            );

            // Fast user dashboards lookup
            $table->index([
                'user_id',
                'is_default'
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_user');
    }
};
