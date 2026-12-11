<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Server files are case-sensitive; MySQL's default collation would treat Config.yml and config.yml as one path.
        $binary = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) ? 'utf8mb4_bin' : null;

        // File history: what a file held before the editor saved over it.
        Schema::create('dutc_file_versions', function (Blueprint $table) use ($binary) {
            $table->id();
            // Pelican's servers and users ids are INT UNSIGNED; MySQL refuses a BIGINT key, as foreignId makes, to them.
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('path', 700)->collation($binary); // fits MySQL's 3072-byte index limit in utf8mb4
            $table->longText('content');
            $table->unsignedInteger('size');
            $table->timestamp('created_at')->nullable();
            $table->index(['server_id', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_file_versions');
    }
};
