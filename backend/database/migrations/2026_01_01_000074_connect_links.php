<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Conta central (ADR-090): quais sistemas externos a pessoa autorizou. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connect_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('client', 40);
            // Identificador da pessoa naquele sistema: um por sistema, para não expor o id interno
            $table->uuid('subject')->unique();
            $table->timestamp('consented_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'client']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connect_links');
    }
};
