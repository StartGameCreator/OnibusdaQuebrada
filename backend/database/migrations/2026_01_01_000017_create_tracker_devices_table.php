<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Rastreadores físicos (GPS embarcado) vinculados a um veículo.
        // O token é mostrado uma única vez; no banco fica só o hash SHA-256.
        Schema::create('tracker_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->string('label', 80);
            $table->string('identifier', 64)->nullable(); // IMEI/número de série (opcional, só para conferência)
            $table->char('token_hash', 64)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->unsignedInteger('accepted_samples')->default(0);
            $table->unsignedInteger('rejected_batches')->default(0); // lotes recebidos sem operação ativa
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['vehicle_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tracker_devices');
    }
};
