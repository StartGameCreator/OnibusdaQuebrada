<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('line_variants', function (Blueprint $table) {
            // De onde veio o trajeto: tracking (viagens reais) ou manual (painel); vazio = importado
            $table->string('route_source', 20)->nullable();
            $table->unsignedSmallInteger('route_trips')->nullable(); // viagens que confirmam o trajeto
            $table->timestamp('route_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('line_variants', fn (Blueprint $table) => $table->dropColumn(['route_source', 'route_trips', 'route_updated_at']));
    }
};
