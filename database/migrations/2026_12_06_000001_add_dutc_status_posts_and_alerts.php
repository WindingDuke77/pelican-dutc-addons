<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1.4.0: announcements, problems written up by hand and planned maintenance; where a page sends its alerts; and which
 * problems have been told about. Each step is guarded, because MySQL keeps half of a migration that failed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dutc_status_posts')) {
            Schema::create('dutc_status_posts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('page_id')->constrained('dutc_status_pages')->cascadeOnDelete();
                // notice, problem or maintenance
                $table->string('kind', 12);
                $table->string('title', 120);
                $table->text('body')->nullable();
                // Later news on it: a list of {at, text}.
                $table->text('updates')->nullable();
                // The rows it is about; empty is the whole page.
                $table->text('items')->nullable();
                $table->dateTime('starts_at');
                $table->dateTime('ends_at')->nullable();
                $table->timestamps();
                $table->index(['page_id', 'ends_at']);
            });
        }

        // Discord address, e-mail and how long to wait. Encrypted, because a Discord address is a key to post with.
        if (!Schema::hasColumn('dutc_status_pages', 'alerts')) {
            Schema::table('dutc_status_pages', fn (Blueprint $table) => $table->text('alerts')->nullable());
        }
        // 0 nothing sent yet, 1 "down" sent, 2 done (back sent, or nothing to send).
        if (!Schema::hasColumn('dutc_status_incidents', 'alerted')) {
            Schema::table('dutc_status_incidents', fn (Blueprint $table) => $table->unsignedTinyInteger('alerted')->default(0));
            // Problems from before the upgrade are not news.
            DB::table('dutc_status_incidents')->update(['alerted' => 2]);
        }
    }

    /** The two new columns stay: dropping one makes SQLite rebuild the table, and they do no harm to 1.3.0. */
    public function down(): void
    {
        Schema::dropIfExists('dutc_status_posts');
    }
};
