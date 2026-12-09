<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        // The code a custom domain's TXT record must hold, and when that record was first seen.
        Schema::table('dutc_network_domains', function (Blueprint $table) {
            $table->string('token', 32)->nullable();
            $table->timestamp('verified_at')->nullable();
        });

        foreach (DB::table('dutc_network_domains')->pluck('id') as $id) {
            DB::table('dutc_network_domains')->where('id', $id)->update(['token' => Str::random(32)]);
        }

        // Domains already live were added before the TXT record was asked for, so they stay live.
        DB::table('dutc_network_domains')->where('dns_ok', true)->update(['verified_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('dutc_network_domains', function (Blueprint $table) {
            $table->dropColumn(['token', 'verified_at']);
        });
    }
};
