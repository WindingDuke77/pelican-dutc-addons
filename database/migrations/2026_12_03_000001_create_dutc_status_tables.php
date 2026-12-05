<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dutc_status_items', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 16);
            // Pelican's node and server ids are INT UNSIGNED; MySQL refuses a BIGINT (foreignId) key to them.
            $table->unsignedInteger('node_id')->nullable();
            $table->foreign('node_id')->references('id')->on('nodes')->cascadeOnDelete();
            $table->unsignedInteger('server_id')->nullable();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->string('label', 100);
            $table->string('note', 191)->nullable();
            $table->string('section', 100);
            $table->text('target')->nullable();
            $table->boolean('shown')->default(false);
            $table->boolean('always_on')->default(false);
            $table->boolean('answers')->default(false);
            $table->integer('sort')->default(0);
            // The last reading, so the page never waits for a node.
            $table->string('state', 16)->default('unknown');
            $table->text('reading')->nullable();
            $table->timestamps();
            $table->unique(['kind', 'node_id']);
            $table->unique(['kind', 'server_id']);
        });

        Schema::create('dutc_status_samples', function (Blueprint $table) {
            $table->foreignId('item_id')->constrained('dutc_status_items')->cascadeOnDelete();
            $table->unsignedInteger('at');
            $table->unsignedInteger('ms');
            $table->index(['item_id', 'at']);
        });

        Schema::create('dutc_status_days', function (Blueprint $table) {
            $table->foreignId('item_id')->constrained('dutc_status_items')->cascadeOnDelete();
            $table->unsignedInteger('day');
            $table->unsignedInteger('up');
            $table->unsignedInteger('total');
            $table->primary(['item_id', 'day']);
        });

        Schema::create('dutc_status_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('dutc_status_items')->cascadeOnDelete();
            $table->unsignedInteger('began');
            $table->unsignedInteger('ended')->nullable();
        });

        Schema::create('dutc_status_settings', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->text('value');
        });
    }

    public function down(): void
    {
        foreach (['settings', 'incidents', 'days', 'samples', 'items'] as $table) {
            Schema::dropIfExists("dutc_status_$table");
        }
    }
};
