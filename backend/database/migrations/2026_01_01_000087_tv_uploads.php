<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Vídeos enviados pelo painel ao serviço externo (ADR-105). Só o código e a situação; o arquivo fica no serviço. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tv_uploads', function (Blueprint $t) {
            $t->id();
            $t->string('code', 64)->unique();                        // código do vídeo no serviço
            $t->string('title', 160);
            $t->unsignedBigInteger('size_bytes');                    // tamanho do arquivo escolhido
            $t->unsignedBigInteger('stored_bytes')->nullable();      // o que ocupa no serviço, com todas as qualidades
            $t->unsignedInteger('duration_seconds')->nullable();
            $t->string('status', 12)->default('uploading');          // uploading, processing, ready, failed
            $t->unsignedSmallInteger('progress')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'updated_at']);
        });
        ForeignKeyIndexer::run(['tv_uploads']);
    }

    public function down(): void
    {
        Schema::dropIfExists('tv_uploads');
    }
};
