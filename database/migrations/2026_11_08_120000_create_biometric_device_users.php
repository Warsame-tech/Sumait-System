<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('biometric_device_users', function (Blueprint $t) {
            $t->id();
            $t->foreignId('device_id')->constrained('biometric_devices')->restrictOnDelete();
            $t->string('device_user_id', 32);
            $t->string('name', 150);
            $t->timestamp('last_read_at');
            $t->timestamps();
            $t->unique(['device_id', 'device_user_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('biometric_device_users'); }
};
