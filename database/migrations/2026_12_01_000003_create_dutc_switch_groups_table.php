<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dutc_switch_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('egg_ids');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_switch_groups');
    }
};
