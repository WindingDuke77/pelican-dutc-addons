<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The subdomain a server shows as its address. No row means its oldest subdomain.
        Schema::create('dutc_primary_subdomains', function (Blueprint $table) {
            $table->id();
            // Pelican's servers ids are INT UNSIGNED; MySQL refuses a BIGINT (foreignId) key to them.
            $table->unsignedInteger('server_id')->unique();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            // No foreign key: the subdomains table belongs to the Subdomains plugin, which may be removed.
            $table->unsignedInteger('subdomain_id');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_primary_subdomains');
    }
};
