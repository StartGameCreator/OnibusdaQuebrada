<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Currículo do agente cultural, no estilo LinkedIn (ADR-043):
 * - culture_credentials: diplomas, certificados, cursos, prêmios, reconhecimentos e editais conquistados.
 *   São informados pelo próprio agente ("declarado"); a equipe pode marcar como conferido.
 * - culture_activities: trajetória (shows, turnês, exposições, festivais, projetos, oficinas, cargos…).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('culture_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('culture_profile_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);                                   // diploma | certificate | course | award | recognition | grant
            $table->string('title', 160);
            $table->string('issuer', 160)->nullable();                    // instituição, festival, órgão
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedTinyInteger('month')->nullable();
            $table->string('level', 30)->nullable();                     // diploma: técnico, graduação…; prêmio: 1º lugar, menção…
            $table->string('credential_code', 80)->nullable();           // código de validação do certificado
            $table->string('url', 500)->nullable();                      // link de validação ou da premiação (https)
            $table->string('description', 600)->nullable();
            $table->foreignId('media_id')->nullable();                   // imagem do certificado (culture_media, role=document)
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['culture_profile_id', 'type', 'sort']);
        });

        Schema::create('culture_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('culture_profile_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16);                                   // show | tour | exhibition | festival | project | workshop | …
            $table->string('title', 160);
            $table->string('organization', 160)->nullable();             // casa, festival, empresa, coletivo, órgão
            $table->string('role', 120)->nullable();                     // vocalista, curador(a), oficineiro(a)…
            $table->string('place', 120)->nullable();
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('start_year');
            $table->unsignedTinyInteger('start_month')->nullable();
            $table->unsignedSmallInteger('end_year')->nullable();
            $table->unsignedTinyInteger('end_month')->nullable();
            $table->boolean('current')->default(false);
            $table->string('description', 1000)->nullable();
            $table->string('url', 500)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['culture_profile_id', 'start_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('culture_activities');
        Schema::dropIfExists('culture_credentials');
    }
};
