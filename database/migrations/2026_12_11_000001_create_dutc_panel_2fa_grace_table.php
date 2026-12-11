<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When each user's 2FA grace period started, and the last reminder sent. Pelican's users ids are INT UNSIGNED.
        Schema::create('dutc_panel_2fa_grace', function (Blueprint $table) {
            $table->unsignedInteger('user_id')->primary();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->timestamp('starts_at');
            $table->unsignedTinyInteger('reminded')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_panel_2fa_grace');
    }
};
