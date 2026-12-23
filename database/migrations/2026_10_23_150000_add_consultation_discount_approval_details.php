<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consultations', function (Blueprint $table) {
            $table->timestamp('discount_approved_at')->nullable();
            $table->string('discount_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('consultations', fn (Blueprint $table) => $table->dropColumn(['discount_approved_at', 'discount_reason']));
    }
};
