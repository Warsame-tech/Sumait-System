<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('patient_uhid_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('patients', function (Blueprint $table) {
            $table->id();

            // UHID: DSH + YYYY + 5-digit sequence
            $table->string('uhid', 12)->unique();

            // Identification
            $table->string('id_type', 50)->nullable();
            $table->string('id_number', 100)->nullable();

            // Demographics
            $table->foreignId('salutation_id')
                ->nullable()
                ->constrained('salutations')
                ->restrictOnDelete();

            $table->string('first_name', 150);
            $table->string('middle_name', 150)->nullable();
            $table->string('last_name', 150)->nullable();

            $table->date('date_of_birth')->nullable();
            $table->boolean('dob_is_estimated')->default(false);

            $table->string('gender', 20)->nullable();

            $table->foreignId('marital_status_id')
                ->nullable()
                ->constrained('marital_statuses')
                ->restrictOnDelete();

            // Contact
            $table->string('mobile_number', 30)->nullable();
            $table->string('alternative_phone', 30)->nullable();

            // Address
            $table->text('address')->nullable();
            $table->string('area', 150)->nullable();
            $table->string('postal_code', 30)->nullable();

            $table->foreignId('state_id')
                ->nullable()
                ->constrained('states')
                ->restrictOnDelete();

            $table->foreignId('city_id')
                ->nullable()
                ->constrained('cities')
                ->restrictOnDelete();

            // Other details
            $table->string('nationality', 100)->nullable();
            $table->string('blood_group', 10)->nullable();

            // Relative / emergency contact
            $table->string('relation_type', 50)->nullable();
            $table->string('relative_name', 150)->nullable();
            $table->string('relative_mobile', 30)->nullable();

            // Stored relative to public/
            $table->string('photo_path', 255)->nullable();

            $table->boolean('is_active')->default(true);

            $table->timestamps();

            // Patient searching
            $table->index(
                ['first_name', 'last_name'],
                'patients_name_index'
            );

            $table->index(
                'mobile_number',
                'patients_mobile_index'
            );

            $table->index(
                ['state_id', 'city_id'],
                'patients_location_index'
            );

            $table->index(
                ['is_active', 'created_at'],
                'patients_status_created_index'
            );

            $table->index(
                'id_number',
                'patients_id_number_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patients');
        Schema::dropIfExists('patient_uhid_sequences');
    }
};
