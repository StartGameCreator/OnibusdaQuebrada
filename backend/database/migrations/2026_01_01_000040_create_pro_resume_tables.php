<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profissionais: currículo e linha do tempo (ADR-052).
 * - pro_credentials: certificados, certificações, diplomas, NRs, cursos técnicos e prêmios (com foto do
 *   certificado). Declarados pelo profissional; a moderação pode marcar como conferido.
 * - pro_experiences: vida profissional antes/fora da plataforma (empregos, autônomo, empresa, formação).
 * - pro_orders.in_history: o profissional pode tirar um serviço feito da linha do tempo pública.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pro_credentials', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->string('type', 16);                         // certificate | certification | diploma | technical | nr | award | other
            $t->string('title', 160);
            $t->string('issuer', 160)->nullable();          // escola, SENAI, fabricante, órgão
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('month')->nullable();
            $t->unsignedSmallInteger('hours')->nullable();  // carga horária
            $t->date('valid_until')->nullable();            // NR e certificações vencem
            $t->string('credential_code', 80)->nullable();  // código de validação
            $t->string('description', 600)->nullable();
            $t->foreignId('media_id')->nullable()->constrained('pro_media')->nullOnDelete();   // foto do certificado
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['pro_profile_id', 'year']);
            $t->index('verified_at');
        });

        Schema::create('pro_experiences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12);                         // employee | self | business | apprentice | freelance | volunteer | education
            $t->string('title', 120);                       // cargo / função / curso
            $t->string('organization', 160)->nullable();    // empresa, obra, escola
            $t->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('start_year');
            $t->unsignedTinyInteger('start_month')->nullable();
            $t->unsignedSmallInteger('end_year')->nullable();
            $t->unsignedTinyInteger('end_month')->nullable();
            $t->boolean('current')->default(false);
            $t->string('description', 1000)->nullable();
            $t->timestamps();
            $t->index(['pro_profile_id', 'start_year']);
        });

        Schema::table('pro_orders', function (Blueprint $t) {
            $t->boolean('in_history')->default(true)->after('cancel_reason');
        });
    }

    public function down(): void
    {
        Schema::table('pro_orders', fn (Blueprint $t) => $t->dropColumn('in_history'));
        Schema::dropIfExists('pro_experiences');
        Schema::dropIfExists('pro_credentials');
    }
};
