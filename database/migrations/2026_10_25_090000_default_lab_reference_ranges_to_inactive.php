<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Change only the default for future inserts. Existing reference definitions are untouched.
        Schema::table('lab_reference_ranges', fn (Blueprint $table) => $table->boolean('is_active')->default(false)->change());
    }

    public function down(): void
    {
        // Never restore an unsafe default that could activate unreviewed clinical definitions.
    }
};
