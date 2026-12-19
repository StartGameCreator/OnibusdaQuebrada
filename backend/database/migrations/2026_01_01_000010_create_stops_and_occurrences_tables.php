<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sequência de pontos de cada sentido (equivalente a stop_times do GTFS, sem horários)
        Schema::create('route_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('line_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('bus_stop_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->timestamps();
            $table->unique(['line_variant_id', 'sequence']);
            $table->index('bus_stop_id');
        });

        /*
         * Passageiros aguardando no ponto ("Estou no ponto"). Anônimo: guarda só o hash do
         * identificador do aparelho; expira sozinho. Nunca é exposto individualmente.
         */
        Schema::create('stop_waits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bus_stop_id')->constrained()->cascadeOnDelete();
            $table->foreignId('transit_line_id')->nullable()->constrained()->nullOnDelete();
            $table->char('device_hash', 64)->unique(); // um aguardo ativo por aparelho
            $table->timestamp('expires_at')->index();
            $table->timestamps();
            $table->index(['bus_stop_id', 'expires_at']);
        });

        Schema::create('occurrences', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('category', 40);
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->string('description', 500)->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('transit_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('operational_session_id')->nullable()->constrained()->nullOnDelete();
            // pending (relato), confirmed (confirmado por colegas), official (validado por fiscal/admin),
            // dismissed (descartado), expired, resolved
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('confirmations')->default(0);
            $table->unsignedSmallInteger('dismissals')->default(0);
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->boolean('is_demo')->default(false);
            $table->timestamps();
            $table->index(['status', 'expires_at']);
            $table->index(['lat', 'lng']);
        });

        Schema::create('occurrence_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('occurrence_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('vote', 10); // confirm, dismiss
            $table->timestamps();
            $table->unique(['occurrence_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('occurrence_votes');
        Schema::dropIfExists('occurrences');
        Schema::dropIfExists('stop_waits');
        Schema::dropIfExists('route_stops');
    }
};
