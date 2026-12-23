<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {

            $table->id();

            // Employee Relationship
            $table->foreignId('employee_id')
                ->nullable()
                ->unique()
                ->constrained('employees')
                ->restrictOnDelete();

            // Group Relationship
            $table->foreignId('group_id')
                ->constrained('groups')
                ->restrictOnDelete();

            // Authentication Details
            $table->string('name', 150);
            $table->string('username', 100)->unique();
            $table->string('email', 150)->nullable()->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');

            // Account Security
            $table->boolean('is_active')->default(true);
            $table->boolean('must_change_password')->default(true);

            // Login Tracking
            $table->timestamp('last_login_at')->nullable();
            $table->ipAddress('last_login_ip')->nullable();

            // Laravel Authentication
            $table->rememberToken();

            $table->timestamps();

            // Additional Indexes
            $table->index('is_active');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
