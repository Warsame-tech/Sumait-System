<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('menus','is_auto_open')) {
            Schema::table('menus',fn(Blueprint $t)=>$t->boolean('is_auto_open')->default(false));
            DB::table('menus')->where('name','Doctor')->update(['is_auto_open'=>true]);
        }
    }
    public function down(): void { Schema::table('menus',fn(Blueprint $t)=>$t->dropColumn('is_auto_open')); }
};
