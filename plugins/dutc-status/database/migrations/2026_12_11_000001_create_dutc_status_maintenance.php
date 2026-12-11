<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 2.1.0: servers in maintenance, see Maintenance. One row per server while it lasts. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dutc_status_maintenance')) {
            Schema::create('dutc_status_maintenance', function (Blueprint $table) {
                // INT UNSIGNED, as Pelican's servers and users ids are.
                $table->unsignedInteger('server_id')->primary();
                $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
                $table->string('message', 500)->nullable();
                $table->dateTime('ends_at')->nullable();
                $table->unsignedInteger('started_by')->nullable();
                $table->foreign('started_by')->references('id')->on('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_status_maintenance');
    }
};
