<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Which DNS records a subdomain gets, per egg. No row means "auto".
        Schema::create('dutc_subdomain_rules', function (Blueprint $table) {
            $table->id();
            // Pelican's eggs ids are INT UNSIGNED; MySQL refuses a BIGINT (foreignId) key to them.
            $table->unsignedInteger('egg_id')->unique();
            $table->foreign('egg_id')->references('id')->on('eggs')->cascadeOnDelete();
            $table->string('records', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_subdomain_rules');
    }
};
