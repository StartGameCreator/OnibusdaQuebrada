<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Profissionais: redes sociais do perfil (lista fechada de plataformas) e contagem de cliques no WhatsApp. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pro_profiles', function (Blueprint $t) {
            $t->json('socials')->nullable()->after('show_whatsapp');
            $t->unsignedInteger('whatsapp_clicks')->default(0)->after('socials');
        });
    }

    public function down(): void
    {
        Schema::table('pro_profiles', fn (Blueprint $t) => $t->dropColumn(['socials', 'whatsapp_clicks']));
    }
};
