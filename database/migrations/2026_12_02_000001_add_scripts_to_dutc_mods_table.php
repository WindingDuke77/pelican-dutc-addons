<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dutc_mods', function (Blueprint $table) {
            $table->text('install_script')->nullable();
            $table->text('uninstall_script')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dutc_mods', function (Blueprint $table) {
            $table->dropColumn(['install_script', 'uninstall_script']);
        });
    }
};
