<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An egg's own DNS records (Admin, Subdomain Records, Edit records), used when its rule is "custom".
        Schema::table('dutc_subdomain_rules', function (Blueprint $table) {
            $table->json('templates')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dutc_subdomain_rules', function (Blueprint $table) {
            $table->dropColumn('templates');
        });
    }
};
