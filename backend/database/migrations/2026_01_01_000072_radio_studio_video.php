<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Câmera do estúdio: janela de vídeo do locutor no site da rádio (provedor + referência, ver StudioVideo). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('radio_stations', function (Blueprint $table) {
            $table->boolean('video_enabled')->default(false);
            $table->string('video_provider', 30)->nullable();
            $table->string('video_ref', 500)->nullable();
            $table->string('video_title', 80)->nullable(); // ex.: "Estúdio ao vivo"
        });
    }

    public function down(): void
    {
        Schema::table('radio_stations', function (Blueprint $table) {
            $table->dropColumn(['video_enabled', 'video_provider', 'video_ref', 'video_title']);
        });
    }
};
