<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_settings', function (Blueprint $table) {
            $table->string('service_area', 30)->default('general');
            $table->dropUnique('accounting_settings_account_unique');
            $table->unique(['setting_group', 'setting_key', 'service_area', 'account_id'], 'accounting_settings_service_account_unique');
        });
    }

    public function down(): void
    {
        // Preserve mappings where one ledger account serves several service areas.
    }
};
