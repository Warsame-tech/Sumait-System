<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('purchase_requests', 'legacy_request_no')) {
            Schema::table('purchase_requests', function (Blueprint $table) {
                $table->string('legacy_request_no', 30)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        // Preserve historical reference aliases even if application code is rolled back.
    }
};
