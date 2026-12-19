<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Saúde do Sistema (ADR-033): série histórica das métricas e registro de mudanças de estado. */
return new class extends Migration
{
    public function up(): void
    {
        // Uma linha por minuto: métricas principais do servidor e estado geral
        Schema::create('system_health_snapshots', function (Blueprint $table) {
            $table->id();
            $table->timestamp('taken_at')->index();
            $table->string('status', 10);                                  // ok | warning | critical | unknown
            $table->decimal('cpu_percent', 5, 1)->nullable();
            $table->decimal('memory_percent', 5, 1)->nullable();
            $table->decimal('disk_percent', 5, 1)->nullable();             // disco mais cheio
            $table->decimal('load1', 6, 2)->nullable();
            $table->unsignedInteger('containers_running')->nullable();
            $table->unsignedInteger('containers_total')->nullable();
            $table->unsignedInteger('db_latency_ms')->nullable();
            $table->unsignedInteger('queue_pending')->nullable();
            $table->unsignedBigInteger('net_rx_bps')->nullable();
            $table->unsignedBigInteger('net_tx_bps')->nullable();
        });

        // Mudanças de estado de cada verificação (ok → atenção → crítico → ok)
        Schema::create('system_health_events', function (Blueprint $table) {
            $table->id();
            $table->string('check_key', 80)->index();
            $table->string('from_status', 10)->nullable();
            $table->string('to_status', 10);
            $table->string('message', 500);
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_health_events');
        Schema::dropIfExists('system_health_snapshots');
    }
};
