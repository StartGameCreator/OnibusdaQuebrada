<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Conversa entre a central da empresa e um profissional (uma por par empresa↔profissional)
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('driver_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
            $table->unique(['company_id', 'driver_user_id']);
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('sender_side', 10); // company, driver
            $table->text('body');
            $table->boolean('is_broadcast')->default(false); // comunicado enviado a todos
            $table->boolean('is_quick_reply')->default(false); // resposta pronta do motorista
            $table->timestamp('read_at')->nullable(); // lida pelo outro lado
            $table->timestamps();
            $table->index(['conversation_id', 'created_at']);
        });

        // Entrada (check-in) e saída (check-out) de veículos em terminais/rodoviárias, detectadas por GPS
        Schema::create('terminal_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operational_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('terminal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('line_variant_id')->constrained()->cascadeOnDelete();
            $table->timestamp('arrived_at');
            $table->timestamp('departed_at')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'arrived_at']);
            $table->index(['operational_session_id', 'departed_at']);
        });

        // Viagem = saída de um terminal até a chegada ao terminal seguinte (base do tempo médio de percurso)
        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operational_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transit_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('line_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('origin_terminal_id')->constrained('terminals')->cascadeOnDelete();
            $table->foreignId('destination_terminal_id')->constrained('terminals')->cascadeOnDelete();
            $table->timestamp('departed_at');
            $table->timestamp('arrived_at');
            $table->unsignedInteger('duration_s');
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'departed_at']);
            $table->index(['line_variant_id', 'departed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');
        Schema::dropIfExists('terminal_visits');
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversations');
    }
};
