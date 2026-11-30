<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The last backdoor scan, FastDL sync or FiveM install of each server.
        Schema::create('dutc_games_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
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
        Schema::create('dutc_games_installs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('server_id')->constrained()->cascadeOnDelete();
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
