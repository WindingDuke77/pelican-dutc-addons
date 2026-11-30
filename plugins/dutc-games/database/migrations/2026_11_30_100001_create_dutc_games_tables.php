<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // v1.0.0 used foreignId() here, which MySQL and MariaDB refuse; a failed install left a table behind that
        // would block the next try (DDL is not rolled back there). Neither table holds anything yet in that case.
        $this->down();

        // Pelican's servers ids are INT UNSIGNED; MySQL refuses a BIGINT (foreignId) key to them.
        $server = fn (Blueprint $table) => $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();

        // The last backdoor scan, FastDL sync or FiveM install of each server.
        Schema::create('dutc_games_runs', function (Blueprint $table) use ($server) {
            $table->id();
            $table->unsignedInteger('server_id');
            $server($table);
            $table->string('kind', 32);
            $table->string('status', 16);
            $table->json('data')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['server_id', 'kind']);
        });

        // Mods installed from CurseForge, so updates and removal know which file is which.
        Schema::create('dutc_games_installs', function (Blueprint $table) use ($server) {
            $table->id();
            $table->unsignedInteger('server_id');
            $server($table);
            $table->string('source', 32);
            $table->unsignedBigInteger('project_id');
            $table->string('name');
            $table->string('folder');
            $table->string('file_name');
            $table->unsignedBigInteger('file_id');
            $table->timestamps();
            $table->unique(['server_id', 'source', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_games_installs');
        Schema::dropIfExists('dutc_games_runs');
    }
};
