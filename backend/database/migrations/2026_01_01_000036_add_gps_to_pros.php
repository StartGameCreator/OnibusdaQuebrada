<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profissionais: localização no padrão IBGE + posição GPS (ADR-046).
 * - pro_profiles: bairro e ponto de onde o profissional sai para atender (GPS do aparelho), gravado
 *   com 3 casas decimais (~110 m). Nunca sai na API pública: serve só para calcular distância.
 * - pro_requests: ponto opcional do cliente (mesma precisão), para avisar quem está realmente perto.
 * Sem ponto, vale o centro do município (malha do IBGE, `geo:ibge --centroids`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pro_profiles', function (Blueprint $t) {
            $t->string('neighborhood', 80)->nullable()->after('administrative_region_id');
            $t->decimal('lat', 8, 5)->nullable()->after('neighborhood');
            $t->decimal('lng', 8, 5)->nullable()->after('lat');
            $t->string('geo_source', 8)->nullable()->after('lng');            // gps
            $t->timestamp('geo_updated_at')->nullable()->after('geo_source');
            $t->index(['status', 'lat', 'lng']);
        });
        Schema::table('pro_requests', function (Blueprint $t) {
            $t->decimal('lat', 8, 5)->nullable()->after('neighborhood');
            $t->decimal('lng', 8, 5)->nullable()->after('lat');
        });
    }

    public function down(): void
    {
        Schema::table('pro_requests', fn (Blueprint $t) => $t->dropColumn(['lat', 'lng']));
        Schema::table('pro_profiles', function (Blueprint $t) {
            $t->dropIndex(['status', 'lat', 'lng']);
            $t->dropColumn(['neighborhood', 'lat', 'lng', 'geo_source', 'geo_updated_at']);
        });
    }
};
