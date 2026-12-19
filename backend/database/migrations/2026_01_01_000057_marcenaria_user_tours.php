<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marceneiros (ADR-072): tutoriais com balões já vistos ou pulados por pessoa (para não repetir em outro aparelho). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_user_tours', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('tour', 40);
            $t->string('status', 8);                      // done | skipped
            $t->unsignedTinyInteger('version')->default(1); // roteiro mudou bastante → versão nova volta a aparecer
            $t->timestamps();
            $t->unique(['user_id', 'tour']);
        });
        ForeignKeyIndexer::run(['mc_user_tours']);
    }

    public function down(): void
    {
        Schema::dropIfExists('mc_user_tours');
    }
};
