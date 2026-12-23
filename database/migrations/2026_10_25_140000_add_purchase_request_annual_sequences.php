<?php

use App\Services\PurchaseRequestNumbering;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('purchase_request_sequences')) {
            Schema::create('purchase_request_sequences', function (Blueprint $table) {
                $table->unsignedSmallInteger('year')->primary();
                $table->unsignedInteger('last_number')->default(0);
            });
        }
        app(PurchaseRequestNumbering::class)->migrateLegacyDrafts();
    }

    public function down(): void
    {
        // Retain issued numbers and high-water marks: rolling back must never permit number reuse.
    }
};
