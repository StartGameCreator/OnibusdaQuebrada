<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Estou disponível" (ADR-047): enquanto o profissional está disponível, a posição do aparelho é obrigatória
 * e atualizada; ao ficar indisponível (ou sem sinal), a posição ao vivo é apagada.
 * Guarda só o último ponto (sem trilha). Sessões registram início, fim e motivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pro_profiles', function (Blueprint $t) {
            $t->boolean('is_available')->default(false)->after('geo_updated_at');
            $t->timestamp('available_since')->nullable()->after('is_available');
            $t->decimal('live_lat', 8, 5)->nullable()->after('available_since');
            $t->decimal('live_lng', 8, 5)->nullable()->after('live_lat');
            $t->unsignedSmallInteger('live_accuracy_m')->nullable()->after('live_lng');
            $t->timestamp('live_at')->nullable()->after('live_accuracy_m');
            $t->index(['is_available', 'live_at']);
        });
        Schema::create('pro_availability_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->timestamp('started_at');
            $t->timestamp('ended_at')->nullable();
            $t->string('end_reason', 12)->nullable();          // manual | no_signal | max_time | gps_denied | paused | suspended
            $t->unsignedInteger('pings')->default(0);
            $t->timestamps();
            $t->index(['pro_profile_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pro_availability_sessions');
        Schema::table('pro_profiles', function (Blueprint $t) {
            $t->dropIndex(['is_available', 'live_at']);
            $t->dropColumn(['is_available', 'available_since', 'live_lat', 'live_lng', 'live_accuracy_m', 'live_at']);
        });
    }
};
