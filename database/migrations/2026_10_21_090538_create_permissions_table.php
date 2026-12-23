<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {

            $table->id();

            // Group Relationship
            $table->foreignId('group_id')
                ->constrained('groups')
                ->restrictOnDelete();

            // Submenu Relationship
            $table->foreignId('submenu_id')
                ->constrained('submenus')
                ->restrictOnDelete();

            // Standard CRUD Permissions
            $table->boolean('can_view')->default(false);
            $table->boolean('can_create')->default(false);
            $table->boolean('can_edit')->default(false);
            $table->boolean('can_delete')->default(false);

            // Special Hospital Permissions
            $table->boolean('can_approve')->default(false);
            $table->boolean('can_verify')->default(false);

            // Accounting Permissions
            $table->boolean('can_post')->default(false);
            $table->boolean('can_reverse')->default(false);

            $table->timestamps();

            // One permission record per group and submenu
            $table->unique(
                ['group_id', 'submenu_id'],
                'permissions_group_submenu_unique'
            );

            // Efficient submenu permission lookup
            $table->index('submenu_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
