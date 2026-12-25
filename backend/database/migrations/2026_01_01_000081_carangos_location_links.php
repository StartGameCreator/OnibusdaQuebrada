<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('car_listings', function (Blueprint $table) {
            // Particular escolhe mostrar o ponto exato (para o comprador chegar); padrão continua a área de ~800 m
            $table->boolean('show_exact_location')->default(false);
        });
        Schema::table('car_advertisers', function (Blueprint $table) {
            // Revenda: link do Google Meu Negócio / Google Maps e o ponto lido dele
            $table->string('maps_url', 300)->nullable();
            $table->decimal('store_lat', 10, 7)->nullable();
            $table->decimal('store_lng', 10, 7)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('car_listings', fn (Blueprint $table) => $table->dropColumn('show_exact_location'));
        Schema::table('car_advertisers', fn (Blueprint $table) => $table->dropColumn(['maps_url', 'store_lat', 'store_lng']));
    }
};
