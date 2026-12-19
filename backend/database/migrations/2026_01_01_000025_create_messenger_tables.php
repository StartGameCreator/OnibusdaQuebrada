<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messenger da Daquebrada (ADR-034): conversas 1:1 entre conexões aceitas, para todo o
 * ecossistema. Canal separado das conversas de trabalho (empresa/rede de profissionais).
 * Bloqueios reaproveitam user_blocks (valem no ecossistema inteiro).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messenger_profiles', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('display_name', 60);
            $table->string('headline', 120)->nullable();                 // ex.: "Repórter no Notícias da Quebrada"
            $table->string('city', 60)->nullable();
            $table->boolean('show_photo')->default(true);
            $table->string('age_band', 10);                              // adult | teen (16–17). Não guardamos data de nascimento
            $table->timestamp('age_declared_at');
            $table->timestamp('terms_accepted_at');
            $table->boolean('discoverable')->default(true);              // aparece na busca (nunca para teen)
            // Presença: tudo desligado por padrão e visível só para conexões
            $table->boolean('show_online')->default(false);
            $table->boolean('show_app')->default(false);
            $table->boolean('show_listening')->default(false);
            $table->string('status_text', 80)->nullable();               // "mensagem pessoal", como no MSN
            $table->timestamp('banned_at')->nullable();
            $table->string('ban_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['discoverable', 'age_band']);
        });

        Schema::create('messenger_connections', function (Blueprint $table) {
            $table->id();
            $table->string('pair_key', 41)->unique();                    // "menorId:maiorId"
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('addressee_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 12);                                // pending | accepted | declined
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['addressee_id', 'status']);
            $table->index(['requester_id', 'status']);
        });

        Schema::create('messenger_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('pair_key', 41)->unique();
            $table->foreignId('user_a_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_b_id')->constrained('users')->cascadeOnDelete();
            $table->boolean('has_teen')->default(false);                 // aplica filtro de links/contatos
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('messenger_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('messenger_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->text('body')->nullable();                            // criptografado no banco; null = eliminado após apagar
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable();                 // "mensagem apagada" para os dois
            $table->timestamp('created_at')->useCurrent();
            $table->index(['messenger_conversation_id', 'id']);
        });

        // Estado de cada pessoa na conversa (lida até, arquivada, silenciada, apagada do meu lado)
        Schema::create('messenger_conversation_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('messenger_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('last_read_message_id')->default(0);
            $table->unsignedBigInteger('cleared_before_id')->default(0);
            $table->boolean('archived')->default(false);
            $table->timestamp('muted_until')->nullable();
            $table->unique(['messenger_conversation_id', 'user_id'], 'msgr_conv_state_unique');
            $table->index('user_id');
        });

        Schema::create('messenger_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('reported_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('messenger_message_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 30);                                // harassment | spam | scam | minor_safety | hate | other
            $table->string('details', 1000)->nullable();
            $table->json('evidence');                                    // cópia das mensagens denunciadas + contexto
            $table->string('status', 12)->default('open');               // open | dismissed | actioned
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('resolution', 255)->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messenger_reports');
        Schema::dropIfExists('messenger_conversation_states');
        Schema::dropIfExists('messenger_messages');
        Schema::dropIfExists('messenger_conversations');
        Schema::dropIfExists('messenger_connections');
        Schema::dropIfExists('messenger_profiles');
    }
};
