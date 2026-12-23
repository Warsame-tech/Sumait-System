<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('biometric_devices', function (Blueprint $t) {
            $t->string('model', 100)->nullable()->change();
            $t->string('serial_number', 64)->nullable()->change();
            $t->json('observed_settings')->nullable();
        });
    }

    public function down(): void
    {
        // Keep draft identities nullable: never invent identifiers during rollback.
        Schema::table('biometric_devices', fn (Blueprint $t) => $t->dropColumn('observed_settings'));
    }
};
