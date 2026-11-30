<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dutc_redaction_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('pattern', 500);
            $table->string('replacement', 100)->default('[redacted]');
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dutc_redaction_rules');
    }
};
