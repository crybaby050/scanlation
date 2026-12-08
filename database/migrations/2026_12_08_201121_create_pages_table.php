<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chapter_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('original_name');
            $table->string('path', 512);
            $table->string('mime_type', 50);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width');
            $table->unsignedInteger('height');
            $table->char('sha256', 64);
            $table->timestamps();

            $table->index(['chapter_id', 'sha256']);
        });

        // Les numéros de page commencent à 1.
        DB::statement('ALTER TABLE pages ADD CONSTRAINT pages_position_positive CHECK ("position" >= 1)');

        // Unicité de la position dans un chapitre, vérifiée seulement à la validation
        // de la transaction (DEFERRABLE INITIALLY DEFERRED) : on peut donc échanger ou
        // décaler des positions pendant la transaction sans conflit temporaire.
        DB::statement('ALTER TABLE pages ADD CONSTRAINT pages_chapter_position_unique UNIQUE (chapter_id, "position") DEFERRABLE INITIALLY DEFERRED');
    }

    public function down(): void
    {
        Schema::dropIfExists('pages');
    }
};