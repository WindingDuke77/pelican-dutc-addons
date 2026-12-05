<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1.0.0 had one page, set up in .env. Now there are many; that one becomes the main page with its PIN, name and rows.
 *
 * Each step is guarded, because MySQL keeps half of a migration that failed. page_id has no foreign key: adding one
 * makes SQLite rebuild the table, which would delete the history with it. Rows of a deleted page go in Models\Page.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dutc_status_pages')) {
            Schema::create('dutc_status_pages', function (Blueprint $table) {
                $table->id();
                // Empty for the panel's own main page. Pelican's user ids are INT UNSIGNED.
                $table->unsignedInteger('user_id')->nullable();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('slug', 40)->unique();
                $table->string('title', 60);
                $table->text('intro')->nullable();
                $table->string('footer', 191)->nullable();
                $table->string('footer_url', 255)->nullable();
                $table->string('logo', 8)->default('panel');
                $table->string('logo_file', 191)->nullable();
                $table->string('accent', 7)->nullable();
                $table->string('background', 7)->nullable();
                $table->string('scheme', 5)->default('auto');
                $table->text('parts')->nullable();
                $table->boolean('locked')->default(true);
                $table->string('pin', 255)->nullable();
                // What was typed, and what has been proven. Only a proven one is served, so nobody can block a name.
                $table->string('domain', 253)->nullable();
                $table->string('verified_domain', 253)->nullable()->unique();
                $table->string('domain_token', 40)->nullable();
                $table->text('domain_state')->nullable();
                $table->boolean('disabled')->default(false);
                $table->timestamps();
            });
        }

        if (!Schema::hasColumn('dutc_status_items', 'page_id')) {
            Schema::table('dutc_status_items', fn (Blueprint $table) => $table->unsignedBigInteger('page_id')->nullable()->index());
        }

        $main = DB::table('dutc_status_pages')->whereNull('user_id')->value('id') ?? DB::table('dutc_status_pages')->insertGetId([
            'slug' => 'main',
            'title' => mb_substr((string) config('dutc-status.title'), 0, 60) ?: 'Status',
            'parts' => json_encode(array_values(array_filter(['machines', 'certificates', 'backups', 'players'], fn (string $part) => (bool) config("dutc-status.$part", true)))),
            'locked' => (bool) config('dutc-status.locked', true),
            'pin' => DB::table('dutc_status_settings')->where('key', 'pin')->value('value'),
            'domain' => config('dutc-status.domain') ?: null,
            'verified_domain' => config('dutc-status.domain') ?: null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('dutc_status_items')->whereNull('page_id')->update(['page_id' => $main]);

        // The same server may now be on several pages.
        foreach (['node', 'server'] as $of) {
            if (Schema::hasIndex('dutc_status_items', "dutc_status_items_kind_{$of}_id_unique")) {
                Schema::table('dutc_status_items', fn (Blueprint $table) => $table->dropUnique("dutc_status_items_kind_{$of}_id_unique"));
            }
            if (!Schema::hasIndex('dutc_status_items', "dutc_status_items_page_$of")) {
                Schema::table('dutc_status_items', fn (Blueprint $table) => $table->unique(['page_id', 'kind', "{$of}_id"], "dutc_status_items_page_$of"));
            }
        }

        // A visit during the update may have kept a list of domains from before the main page existed.
        cache()->forget('dutc-status.domains');
    }

    /** The old unique keys do not come back: one server on two pages would not fit them. */
    public function down(): void
    {
        Schema::dropIfExists('dutc_status_pages');
    }
};
