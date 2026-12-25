<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('car_listings', function (Blueprint $table) {
            // Valor FIPE do mês para os cartões da busca; o agendador atualiza a cada nova tabela (carangos:fipe)
            $table->unsignedBigInteger('fipe_price_cents')->nullable();
            $table->string('fipe_month', 30)->nullable();       // "dezembro de 2026", sempre exibido junto do valor
            $table->string('fipe_reference', 10)->nullable();   // código do mês já conferido (mesmo sem valor)
            $table->index(['status', 'fipe_reference']);
        });
    }

    public function down(): void
    {
        Schema::table('car_listings', function (Blueprint $table) {
            $table->dropIndex(['status', 'fipe_reference']);
            $table->dropColumn(['fipe_price_cents', 'fipe_month', 'fipe_reference']);
        });
    }
};
