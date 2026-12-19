<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fase 3 — Rede de comunicação entre profissionais verificados (mesma empresa e entre empresas). */
return new class extends Migration
{
    public function up(): void
    {
        // Arquivos privados (mensagens e ocorrências). Servidos só por URL temporária assinada.
        Schema::create('message_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 12); // image, audio, video, document
            $table->string('disk', 20)->default('local');
            $table->string('path', 500);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('duration_s')->nullable();
            $table->string('original_name', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('chat_rooms', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10); // direct, group
            // company, line, city, terminal, custom, official (canal de comunicados)
            $table->string('scope', 12)->default('custom');
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->string('name', 120)->nullable();
            $table->string('direct_key', 50)->nullable()->unique(); // "menorId:maiorId" para conversa privada
            $table->boolean('only_admins_post')->default(false); // comunicados oficiais
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['scope', 'scope_id', 'type'], 'chat_rooms_scope_unique');
        });

        Schema::create('chat_room_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10)->default('member'); // admin, member
            $table->unsignedBigInteger('last_read_message_id')->nullable();
            $table->boolean('muted')->default(false);
            $table->timestamps();
            $table->unique(['chat_room_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_room_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 12)->default('text'); // text, image, audio, video, document, system
            $table->text('body')->nullable();
            $table->foreignId('attachment_id')->nullable()->constrained('message_attachments')->nullOnDelete();
            $table->foreignId('reply_to_id')->nullable()->constrained('chat_messages')->nullOnDelete();
            $table->boolean('is_announcement')->default(false);
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete(); // moderação
            $table->timestamps();
            $table->softDeletes();
            $table->index(['chat_room_id', 'id']);
        });

        Schema::create('message_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('chat_message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 30); // harassment, spam, violence, privacy, fake, other
            $table->string('details', 500)->nullable();
            $table->string('status', 15)->default('open'); // open, actioned, dismissed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->unique(['chat_message_id', 'reporter_id']);
            $table->index('status');
        });

        Schema::create('user_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['blocker_id', 'blocked_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('chat_suspended_until')->nullable()->after('status');
        });

        // Fotos de ocorrências (prompt: occurrence_attachments)
        Schema::create('occurrence_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('occurrence_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_attachment_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('occurrence_attachments');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('chat_suspended_until'));
        Schema::dropIfExists('user_blocks');
        Schema::dropIfExists('message_reports');
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_room_members');
        Schema::dropIfExists('chat_rooms');
        Schema::dropIfExists('message_attachments');
    }
};
