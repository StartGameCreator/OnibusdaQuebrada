<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operational_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('line_variant_id')->constrained()->restrictOnDelete();
            $table->string('shift', 20);
            $table->string('source', 20)->default('pwa'); // pwa, native, hardware, simulator
            $table->string('status', 20)->default('active'); // active, ended, expired
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 40)->nullable(); // user, idle_timeout, admin, replaced
            $table->timestamp('last_position_at')->nullable();
            $table->timestamp('last_history_at')->nullable();
            $table->unsignedInteger('accepted_samples')->default(0);
            $table->unsignedInteger('rejected_samples')->default(0);
            $table->string('device_label', 120)->nullable();
            $table->boolean('is_demo')->default(false);
            // Preenchidas só enquanto a sessão está ativa; índices únicos impedem sessões duplicadas.
            $table->unsignedBigInteger('active_vehicle_key')->nullable()->unique();
            $table->unsignedBigInteger('active_user_key')->nullable()->unique();
            $table->timestamps();
            $table->index(['status', 'last_position_at']);
            $table->index(['company_id', 'started_at']);
        });

        // Última posição conhecida persistida (Redis é a fonte primária do tempo real)
        Schema::create('vehicle_positions', function (Blueprint $table) {
            $table->foreignId('vehicle_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('operational_session_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->float('speed_kmh')->nullable();
            $table->float('heading')->nullable();
            $table->float('accuracy_m')->nullable();
            $table->timestamp('recorded_at');
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('vehicle_position_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operational_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('line_variant_id')->constrained()->cascadeOnDelete();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->float('speed_kmh')->nullable();
            $table->float('heading')->nullable();
            $table->float('accuracy_m')->nullable();
            $table->boolean('is_offline_replay')->default(false);
            $table->timestamp('recorded_at');
            $table->timestamp('received_at');
            $table->index(['operational_session_id', 'recorded_at'], 'vph_session_time');
            $table->index(['vehicle_id', 'recorded_at'], 'vph_vehicle_time');
            $table->index('recorded_at');
        });
        // Consultas espaciais (pontos próximos, Fase 2) usarão coluna POINT SRID 4326 com índice
        // espacial em bus_stops; o histórico é consultado por sessão/tempo, não por área.
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_position_history');
        Schema::dropIfExists('vehicle_positions');
        Schema::dropIfExists('operational_sessions');
    }
};
