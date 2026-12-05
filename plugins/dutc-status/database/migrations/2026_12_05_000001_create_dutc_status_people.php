<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An admin's choices for one person (Admin, Users, Status pages). Empty is the panel's setting. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dutc_status_people')) {
            Schema::create('dutc_status_people', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->primary();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->boolean('allowed')->nullable();
                $table->unsignedSmallInteger('pages')->nullable();
                $table->unsignedSmallInteger('servers')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_status_people');
    }
};
