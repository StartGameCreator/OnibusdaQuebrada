<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Barbeiros da Quebrada: link do perfil no Google Meu Negócio / Google Maps.
 * Só links do Google (lista fechada em GoogleMapsLink); a localização lida do link preenche lat/lng.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bb_shops', function (Blueprint $t) {
            $t->string('google_maps_url', 300)->nullable()->after('instagram');
        });
    }

    public function down(): void
    {
        Schema::table('bb_shops', function (Blueprint $t) {
            $t->dropColumn('google_maps_url');
        });
    }
};
