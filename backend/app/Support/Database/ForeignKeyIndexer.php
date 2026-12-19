<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PostgreSQL não cria índice para chave estrangeira (o MySQL criava). Cria um índice para cada chave
 * estrangeira ainda não coberta por outro índice (ADR-062). Idempotente; só age no PostgreSQL.
 * Use no fim de toda migração que cria chaves estrangeiras: ForeignKeyIndexer::run(['tabela', ...]).
 */
final class ForeignKeyIndexer
{
    /** @param list<string>|null $only tabelas a conferir (null = todas do schema atual) */
    public static function run(?array $only = null): int
    {
        if (DB::getDriverName() !== 'pgsql') {
            return 0;
        }
        $schema = DB::selectOne('select current_schema() as s')->s ?? 'public';
        $created = 0;
        foreach (Schema::getTables() as $t) {
            if (($t['schema'] ?? $schema) !== $schema || ($only !== null && ! in_array($t['name'], $only, true))) {
                continue;
            }
            $table = $t['name'];
            $indexes = array_map(fn ($i) => array_map('strval', $i['columns']), Schema::getIndexes($table));
            foreach (Schema::getForeignKeys($table) as $fk) {
                $cols = array_map('strval', $fk['columns']);
                foreach ($indexes as $ix) {
                    if (array_slice($ix, 0, count($cols)) === $cols) {
                        continue 2;
                    }
                }
                $name = substr($table.'_'.implode('_', $cols), 0, 48).'_fk_'.substr(md5($table.implode(',', $cols)), 0, 6);
                $quoted = implode(', ', array_map(fn ($c) => '"'.$c.'"', $cols));
                DB::statement("CREATE INDEX IF NOT EXISTS \"{$name}\" ON \"{$table}\" ({$quoted})");
                $indexes[] = $cols;
                $created++;
            }
        }

        return $created;
    }
}
