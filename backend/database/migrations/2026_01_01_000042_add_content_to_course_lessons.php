<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cursos (ADR-055): o conteúdo escrito da aula fica no projeto (texto em Markdown restrito) e o vídeo,
 * opcional, continua na plataforma de quem gravou. Aula pode ser só texto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_lessons', function (Blueprint $t) {
            $t->longText('content')->nullable()->after('description');
            $t->string('provider', 20)->nullable()->change();
            $t->string('ref', 300)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('course_lessons', fn (Blueprint $t) => $t->dropColumn('content'));
    }
};
