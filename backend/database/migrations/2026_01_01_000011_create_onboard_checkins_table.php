<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * "Estou neste ônibus": usuários do app a bordo de uma viagem em andamento. Anônimo (HMAC do
         * identificador aleatório do aparelho), um por aparelho, expira sozinho e perde efeito quando
         * a operação do veículo termina. Exposto apenas como contagem/proporção agregada.
         */
        Schema::create('onboard_checkins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('operational_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->char('device_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
            $table->index(['operational_session_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboard_checkins');
    }
};
