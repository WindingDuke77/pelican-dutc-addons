<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pelican's servers and users ids are INT UNSIGNED, so the keys to them are too.

        // Server notes: one per server, with who changed them last.
        Schema::create('dutc_servers_notes', function (Blueprint $table) {
            $table->unsignedInteger('server_id')->primary();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->text('notes');
            $table->unsignedInteger('updated_by')->nullable();
            $table->foreign('updated_by')->references('id')->on('users')->nullOnDelete();
            $table->timestamps();
        });

        // Saved console commands, up to 12 per server, shown in "sort" order.
        Schema::create('dutc_servers_console_buttons', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->string('label', 40);
            $table->string('command', 255);
            $table->boolean('confirm')->default(false);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['server_id', 'sort']);
        });

        // Idle shutdown: servers that stop after this many minutes with nobody on.
        Schema::create('dutc_servers_idle', function (Blueprint $table) {
            $table->unsignedInteger('server_id')->primary();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->unsignedSmallInteger('minutes');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_servers_idle');
        Schema::dropIfExists('dutc_servers_console_buttons');
        Schema::dropIfExists('dutc_servers_notes');
    }
};
