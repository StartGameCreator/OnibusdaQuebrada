<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Padrão PostgreSQL (ADR-061): extensão unaccent para as buscas de texto sem diferenciar acentos
 * (macro whereLikeText no AppServiceProvider). Em outros bancos (SQLite dos testes) não faz nada.
 * unaccent é uma extensão "trusted": o dono do banco pode criá-la sem superusuário.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
        }
    }

    public function down(): void
    {
        // Mantém a extensão (pode ser usada por outros objetos do banco).
    }
};
