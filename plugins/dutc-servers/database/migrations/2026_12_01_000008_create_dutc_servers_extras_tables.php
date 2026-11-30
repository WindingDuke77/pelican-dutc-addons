<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The game (egg) a server ran when each backup was made. Pelican's backups ids are BIGINT, so foreignId fits.
        Schema::create('dutc_servers_backup_games', function (Blueprint $table) {
            $table->foreignId('backup_id')->primary()->constrained('backups')->cascadeOnDelete();
            $table->string('egg_name', 191);
        });

        // Subusers whose routine log entries keep the event but not its details. Subusers ids are INT UNSIGNED.
        Schema::create('dutc_servers_reduced_logging', function (Blueprint $table) {
            $table->unsignedInteger('subuser_id')->primary();
            $table->foreign('subuser_id')->references('id')->on('subusers')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_servers_reduced_logging');
        Schema::dropIfExists('dutc_servers_backup_games');
    }
};
