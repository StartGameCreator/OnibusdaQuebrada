<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL não cria índice para chave estrangeira (o MySQL criava sozinho). Sem índice, filtros por esses
 * campos (ex.: todas as fotos de um imóvel) e exclusões em cascata varrem a tabela inteira.
 * Cria um índice para cada chave estrangeira que ainda não está coberta por outro índice (ADR-062).
 * Só no PostgreSQL; idempotente (pode rodar de novo). A auditoria em Saúde do Sistema → Banco de dados
 * avisa se uma migração futura criar chave estrangeira sem índice.
 */
return new class extends Migration
{
    public function up(): void
    {
        ForeignKeyIndexer::run();
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach (DB::select("select indexname from pg_indexes where schemaname = current_schema() and indexname like '%\\_fk\\_%'") as $i) {
            DB::statement('DROP INDEX IF EXISTS "'.$i->indexname.'"');
        }
    }
};
