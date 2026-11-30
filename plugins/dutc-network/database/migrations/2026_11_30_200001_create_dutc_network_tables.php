<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dutc_network_gateways', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address');
            $table->string('admin_url');
            $table->text('auth_header')->nullable();
            $table->timestamp('pushed_at')->nullable();
            $table->text('push_error')->nullable();
            $table->timestamps();
        });

        Schema::create('dutc_network_domains', function (Blueprint $table) {
            $table->id();
            $table->string('domain', 253)->unique();
            $table->foreignId('gateway_id')->constrained('dutc_network_gateways')->cascadeOnDelete();
            // Pelican's ids are INT UNSIGNED; MySQL refuses a BIGINT (foreignId) key to them.
            $table->unsignedInteger('server_id');
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->unsignedInteger('port');
            $table->boolean('dns_ok')->default(false);
            $table->timestamp('dns_checked_at')->nullable();
            $table->timestamps();
        });

        // Eggs whose ports Firewall Health does not test, because TCP says nothing about a UDP-only game.
        Schema::create('dutc_network_udp_eggs', function (Blueprint $table) {
            $table->unsignedInteger('egg_id')->primary();
            $table->foreign('egg_id')->references('id')->on('eggs')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_network_udp_eggs');
        Schema::dropIfExists('dutc_network_domains');
        Schema::dropIfExists('dutc_network_gateways');
    }
};
