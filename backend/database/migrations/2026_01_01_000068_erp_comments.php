<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP Fase 8 (ADR-084): comentários internos da equipe em projetos, pedidos e ordens de produção (seção 33).
 * Anotação de equipe, imutável (quem escreveu apaga em até 15 minutos); não aparece para o cliente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('target_type', 20);                          // project | order | production_order
            $t->unsignedBigInteger('target_id');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('body', 2000);
            $t->timestamp('created_at');
            $t->index(['workshop_id', 'target_type', 'target_id']);
        });
        ForeignKeyIndexer::run(['mc_comments']);
    }

    public function down(): void
    {
        Schema::dropIfExists('mc_comments');
    }
};
