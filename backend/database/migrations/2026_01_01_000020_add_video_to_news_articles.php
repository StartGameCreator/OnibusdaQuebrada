<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Matéria em vídeo (YouTube ou Facebook). Nunca guardamos o HTML do iframe colado:
        // só o provedor e a referência, e o endereço de incorporação é montado pelo sistema.
        Schema::table('news_articles', function (Blueprint $table) {
            $table->string('format', 10)->default('article')->after('status');   // article, video
            $table->string('video_provider', 10)->nullable()->after('format');   // youtube, facebook
            $table->string('video_ref', 500)->nullable()->after('video_provider'); // ID do YouTube ou URL canônica do Facebook
            $table->boolean('video_is_live')->default(false)->after('video_ref');  // transmissão ao vivo
            $table->unsignedSmallInteger('carousel_order')->nullable()->after('is_featured'); // posição no carrossel (menor primeiro)
            $table->index(['format', 'status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::table('news_articles', function (Blueprint $table) {
            $table->dropIndex(['format', 'status', 'published_at']);
            $table->dropColumn(['format', 'video_provider', 'video_ref', 'video_is_live', 'carousel_order']);
        });
    }
};
