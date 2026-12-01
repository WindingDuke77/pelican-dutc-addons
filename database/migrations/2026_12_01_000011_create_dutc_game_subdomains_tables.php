<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Domains on Cloudflare that game subdomains go under, added in Admin, Subdomains.
        Schema::create('dutc_dns_domains', function (Blueprint $table) {
            $table->id();
            $table->string('name', 191)->unique();
            // Found from the name when the domain is added; a domain such as games.example.com uses example.com's zone.
            $table->string('zone_id', 64);
            $table->timestamps();
        });

        Schema::create('dutc_subdomains', function (Blueprint $table) {
            $table->id();
            // Pelican's servers ids are INT UNSIGNED; MySQL refuses a BIGINT (foreignId) key to them.
            $table->unsignedInteger('server_id');
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            // A domain with subdomains under it cannot be removed (the page refuses), so no cascade here.
            $table->foreignId('domain_id')->constrained('dutc_dns_domains')->restrictOnDelete();
            $table->string('name', 63);
            $table->timestamps();
            $table->unique(['domain_id', 'name']);
        });

        // How many subdomains a server's users may add; a server with no row gets the default from the settings.
        Schema::create('dutc_subdomain_limits', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('server_id')->unique();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->unsignedSmallInteger('limit');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_subdomain_limits');
        Schema::dropIfExists('dutc_subdomains');
        Schema::dropIfExists('dutc_dns_domains');
    }
};
