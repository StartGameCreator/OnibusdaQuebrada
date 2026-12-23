<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Chave de transmissão da câmera do locutor (servidor de vídeo próprio, ADR-092): só o SHA-256 fica no banco. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('radio_stations', function (Blueprint $t) {
            $t->string('video_key_hash', 64)->nullable();
            $t->timestamp('video_key_set_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('radio_stations', function (Blueprint $t) {
            $t->dropColumn(['video_key_hash', 'video_key_set_at']);
        });
    }
};
