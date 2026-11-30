<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dutc_servers_splits', function (Blueprint $table) {
            $table->id();
            // Pelican's ids are INT UNSIGNED; MySQL refuses a BIGINT (foreignId) key to them.
            $table->unsignedInteger('parent_id');
            $table->unsignedInteger('child_id')->unique();
            $table->foreign('parent_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('child_id')->references('id')->on('servers')->cascadeOnDelete();
            // What was moved from the parent (MiB, MiB, % of a core; CPU 0 when the parent's was unlimited and shared).
            $table->unsignedInteger('memory');
            $table->unsignedInteger('disk');
            $table->unsignedInteger('cpu');
            // The parent's spare port the child took, if it took one; it goes back with the rest.
            $table->unsignedInteger('allocation_id')->nullable();
            $table->foreign('allocation_id')->references('id')->on('allocations')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_servers_splits');
    }
};
