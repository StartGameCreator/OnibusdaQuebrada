<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Conta Google conectada pelo jornalista para a Agenda/Meet (mesma conta do login no painel)
        Schema::create('google_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('email', 191);
            $table->text('refresh_token');                // criptografado
            $table->text('access_token')->nullable();     // criptografado
            $table->timestamp('access_expires_at')->nullable();
            $table->string('scopes', 1000)->nullable();
            $table->timestamps();
        });

        // Reuniões da redação (Google Meet criado pelo Google Agenda do organizador)
        Schema::create('meetings', function (Blueprint $table) {
            $table->id();
            $table->string('title', 160);
            $table->text('agenda')->nullable();                       // pauta (Markdown)
            $table->foreignId('organizer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('news_article_id')->nullable()->constrained()->nullOnDelete(); // matéria relacionada
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->string('status', 12)->default('scheduled');     // scheduled, canceled
            $table->boolean('is_instant')->default(false);
            $table->string('meet_url', 255)->nullable();
            $table->string('meet_code', 40)->nullable();
            $table->string('google_event_id', 255)->nullable();
            $table->string('google_event_link', 500)->nullable();
            $table->longText('notes')->nullable();                     // ata (Markdown)
            $table->unsignedInteger('notes_version')->default(0);
            $table->foreignId('notes_updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('summary')->nullable();                       // resumo gerado (revisável)
            $table->timestamps();
            $table->index(['status', 'starts_at']);
        });

        Schema::create('meeting_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('response', 10)->default('pending');     // pending, yes, no, maybe
            $table->timestamp('joined_at')->nullable();              // clicou em "Entrar" pelo painel
            $table->timestamps();
            $table->unique(['meeting_id', 'user_id']);
        });

        Schema::create('meeting_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('meeting_id')->constrained()->cascadeOnDelete();
            $table->string('text', 300);
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->boolean('done')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_tasks');
        Schema::dropIfExists('meeting_participants');
        Schema::dropIfExists('meetings');
        Schema::dropIfExists('google_accounts');
    }
};
