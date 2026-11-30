<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per server, step (60, 300 or 3600 seconds) and bucket start. Bytes for memory, disk and traffic.
        Schema::create('dutc_metrics_samples', function (Blueprint $table) {
            $table->id();
            // Pelican's servers ids are INT UNSIGNED; MySQL refuses a BIGINT (foreignId) key to them.
            $table->unsignedInteger('server_id');
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->unsignedInteger('step');
            $table->unsignedInteger('bucket');
            $table->unsignedInteger('samples')->default(0);
            $table->double('cpu')->default(0);
            $table->double('cpu_max')->default(0);
            $table->unsignedBigInteger('memory')->default(0);
            $table->unsignedBigInteger('memory_max')->default(0);
            $table->unsignedBigInteger('disk')->default(0);
            $table->unsignedBigInteger('rx')->default(0);
            $table->unsignedBigInteger('tx')->default(0);

            $table->unique(['server_id', 'step', 'bucket']);
            $table->index(['step', 'bucket']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_metrics_samples');
    }
};
