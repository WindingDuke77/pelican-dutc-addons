<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dutc_panel_settings', function (Blueprint $table) {
            $table->string('key', 64)->primary();
            $table->longText('value')->nullable();
            $table->timestamps();
        });

        Schema::create('dutc_panel_email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('notification', 191);
            $table->string('locale', 10);
            $table->string('subject', 191);
            $table->text('body');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
            $table->unique(['notification', 'locale']);
        });

        // Pelican's users ids are INT UNSIGNED, so no foreignId() here (MySQL would refuse the key).
        Schema::create('dutc_panel_emails', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->nullable();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->string('to', 191);
            $table->string('subject', 191)->nullable();
            $table->string('notification', 191)->nullable();
            $table->boolean('templated')->default(false);
            $table->string('status', 16)->default('sending');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('dutc_panel_sso_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('redirect', 191)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_panel_sso_tokens');
        Schema::dropIfExists('dutc_panel_emails');
        Schema::dropIfExists('dutc_panel_email_templates');
        Schema::dropIfExists('dutc_panel_settings');
    }
};
