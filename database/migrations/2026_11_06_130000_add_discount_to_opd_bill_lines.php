<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('opd_bill_lines', function (Blueprint $table) {
            $table->decimal('discount_amount', 12, 2)->default(0);
        });
    }

    public function down(): void
    {
        if (DB::table('opd_bill_lines')->where('discount_amount', '>', 0)->exists()) {
            throw new RuntimeException('OPD line discount history exists.');
        }
        Schema::table('opd_bill_lines', function (Blueprint $table) {
            $table->dropColumn('discount_amount');
        });
    }
};
