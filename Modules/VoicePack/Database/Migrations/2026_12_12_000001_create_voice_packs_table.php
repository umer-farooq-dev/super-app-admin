<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_packs', function (Blueprint $table) {
            $table->id();
            $table->string('prompt_key', 120);
            $table->string('scope', 40)->default('ui');
            $table->string('language', 20)->default('fr');
            $table->string('title', 191);
            $table->string('audio_file', 255);
            $table->unsignedSmallInteger('duration_sec')->nullable();
            $table->boolean('status')->default(true);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();

            $table->unique(['prompt_key', 'language']);
            $table->index(['language', 'scope', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('voice_packs');
    }
};
