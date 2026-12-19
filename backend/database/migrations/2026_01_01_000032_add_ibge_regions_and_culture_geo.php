<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * IBGE e mapa da cultura (ADR-041):
 * - states: região do IBGE (N, NE, CO, SE, S), preenchida pelo importador `geo:ibge`.
 * - culture_profiles: ponto do agente no mapa da cultura, só com consentimento, arredondado
 *   (~1 km). Sem ponto, o painel usa o centro do município (vindo da malha do IBGE).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('states', function (Blueprint $table) {
            $table->string('region_code', 2)->nullable()->after('ibge_code');
            $table->string('region_name', 20)->nullable()->after('region_code');
        });
        Schema::table('culture_profiles', function (Blueprint $table) {
            $table->decimal('lat', 8, 5)->nullable()->after('administrative_region_id');
            $table->decimal('lng', 8, 5)->nullable()->after('lat');
            $table->string('geo_source', 8)->nullable()->after('lng');        // gps | pin
            $table->timestamp('geo_consent_at')->nullable()->after('geo_source');
            $table->index(['status', 'lat', 'lng']);
        });
    }

    public function down(): void
    {
        Schema::table('culture_profiles', function (Blueprint $table) {
            $table->dropIndex(['status', 'lat', 'lng']);
            $table->dropColumn(['lat', 'lng', 'geo_source', 'geo_consent_at']);
        });
        Schema::table('states', function (Blueprint $table) {
            $table->dropColumn(['region_code', 'region_name']);
        });
    }
};
