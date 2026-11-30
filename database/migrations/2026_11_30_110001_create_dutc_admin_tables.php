<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dutc_admin_locations', function (Blueprint $table) {
            $table->id();
            $table->string('short', 60)->unique();
            $table->string('description', 191)->nullable();
            $table->timestamps();
        });

        // Pelican's node ids are INT UNSIGNED, so no foreignId() for them (MySQL would refuse the key).
        Schema::create('dutc_admin_location_node', function (Blueprint $table) {
            $table->foreignId('location_id')->constrained('dutc_admin_locations')->cascadeOnDelete();
            $table->unsignedInteger('node_id')->unique();
            $table->foreign('node_id')->references('id')->on('nodes')->cascadeOnDelete();
        });

        Schema::create('dutc_admin_imports', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('source', 32);
            $table->json('counts');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_admin_imports');
        Schema::dropIfExists('dutc_admin_location_node');
        Schema::dropIfExists('dutc_admin_locations');
    }
};
