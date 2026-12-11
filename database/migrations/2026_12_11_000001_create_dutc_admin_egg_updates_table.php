<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The last check of each egg in use against its source. No remote_hash means the check failed.
        Schema::create('dutc_admin_egg_updates', function (Blueprint $table) {
            $table->unsignedInteger('egg_id')->primary();
            $table->foreign('egg_id')->references('id')->on('eggs')->cascadeOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->json('changes')->nullable();
            $table->string('remote_hash', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_admin_egg_updates');
    }
};
