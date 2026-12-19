<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audiência da rádio (ADR-032). Nenhuma tabela guarda usuário, IP, user agent completo ou
 * coordenada exata: só a origem da audição, o tipo de aparelho e, com consentimento, a célula
 * geográfica aproximada (geohash) e o município/região administrativa mais próximos.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Sessões de audição (brutas, apagadas após raw_retention_days)
        Schema::create('radio_listen_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();                       // gerado no aparelho a cada "play"
            $table->string('source', 20);                        // onibus_app | radio_site | news_site
            $table->string('platform', 10);                      // web | pwa | android | ios
            $table->string('device', 10);                        // mobile | tablet | desktop
            $table->string('via', 20)->default('direct');        // de onde chegou ao site (onibus, noticias, lojas, google, whatsapp…)
            $table->string('campaign', 60)->nullable();          // utm_campaign
            $table->boolean('logged_in')->default(false);        // tinha conta logada (sem guardar quem)
            $table->boolean('geo_consent')->default(false);
            $table->string('geo_cell', 12)->nullable();          // geohash aproximado
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('radio_program_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('was_live')->default(false);         // locutor ao vivo no início
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('listened_seconds')->default(0);
            $table->index('started_at');
            $table->index('last_seen_at');
        });

        // Agregado por hora (fica para sempre)
        Schema::create('radio_audience_hourly', function (Blueprint $table) {
            $table->id();
            $table->timestamp('hour');
            $table->string('source', 20);
            $table->string('platform', 10);
            $table->string('via', 20);
            $table->boolean('logged_in');
            $table->unsignedInteger('sessions')->default(0);
            $table->unsignedBigInteger('listened_seconds')->default(0);
            $table->unsignedInteger('geo_sessions')->default(0);
            $table->unique(['hour', 'source', 'platform', 'via', 'logged_in'], 'radio_aud_hourly_unique');
        });

        // Pico de ouvintes simultâneos por hora e origem
        Schema::create('radio_audience_peaks', function (Blueprint $table) {
            $table->id();
            $table->timestamp('hour');
            $table->string('source', 20);                        // inclui "all"
            $table->unsignedInteger('peak')->default(0);
            $table->unique(['hour', 'source']);
        });

        // Agregado geográfico por dia (só de quem consentiu)
        Schema::create('radio_audience_geo_daily', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('source', 20);
            $table->unsignedBigInteger('municipality_key')->default(0);   // 0 = fora da região / sem município
            $table->unsignedBigInteger('region_key')->default(0);         // região administrativa do DF (0 = nenhuma)
            $table->string('geo_cell', 12)->default('');
            $table->unsignedInteger('sessions')->default(0);
            $table->unsignedBigInteger('listened_seconds')->default(0);
            $table->unique(['day', 'source', 'municipality_key', 'region_key', 'geo_cell'], 'radio_aud_geo_unique');
        });

        // Audiência por programa por dia
        Schema::create('radio_audience_programs', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->unsignedBigInteger('program_key')->default(0);       // 0 = programação musical
            $table->string('source', 20);
            $table->unsignedInteger('sessions')->default(0);
            $table->unsignedBigInteger('listened_seconds')->default(0);
            $table->unique(['day', 'program_key', 'source']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('radio_audience_programs');
        Schema::dropIfExists('radio_audience_geo_daily');
        Schema::dropIfExists('radio_audience_peaks');
        Schema::dropIfExists('radio_audience_hourly');
        Schema::dropIfExists('radio_listen_sessions');
    }
};
