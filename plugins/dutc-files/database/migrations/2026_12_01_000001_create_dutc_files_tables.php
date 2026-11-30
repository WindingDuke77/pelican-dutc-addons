<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pelican's users and servers ids are INT UNSIGNED; MySQL refuses a BIGINT (foreignId) key to them.
        $user = fn (Blueprint $table) => $table->foreign('user_id')->references('id')->on('users');
        $server = fn (Blueprint $table) => $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        // Server files are case-sensitive; MySQL's default collation would treat Config.yml and config.yml as one path.
        $binary = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) ? 'utf8mb4_bin' : null;

        Schema::create('dutc_favourite_files', function (Blueprint $table) use ($user, $server, $binary) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->unsignedInteger('server_id');
            $user($table)->cascadeOnDelete();
            $server($table);
            $table->string('path', 700)->collation($binary); // fits MySQL's 3072-byte unique index limit in utf8mb4
            $table->boolean('is_directory')->default(false);
            $table->timestamps();
            $table->unique(['user_id', 'server_id', 'path']);
        });

        Schema::create('dutc_trash_items', function (Blueprint $table) use ($user, $server, $binary) {
            $table->id();
            $table->unsignedInteger('server_id');
            $table->unsignedInteger('user_id')->nullable();
            $server($table);
            $user($table)->nullOnDelete();
            $table->string('original_path', 1024)->collation($binary);
            $table->string('slot', 64);
            $table->string('name');
            $table->boolean('is_directory')->default(false);
            $table->unsignedBigInteger('size')->default(0);
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('dutc_git_repos', function (Blueprint $table) use ($server, $binary) {
            $table->id();
            $table->unsignedInteger('server_id');
            $server($table);
            $table->string('path', 700)->collation($binary); // fits MySQL's 3072-byte unique index limit in utf8mb4
            $table->string('url', 512);
            $table->string('branch', 255);
            $table->timestamps();
            $table->unique(['server_id', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_git_repos');
        Schema::dropIfExists('dutc_trash_items');
        Schema::dropIfExists('dutc_favourite_files');
    }
};
