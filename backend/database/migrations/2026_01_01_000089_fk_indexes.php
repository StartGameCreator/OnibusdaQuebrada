<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices nas chaves estrangeiras que o db:audit apontou sem índice
 * (apagar um usuário varria a tabela inteira). As tabelas wa_* são do WhatsApp CRM e ficam com ele.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'bb_follows' => 'user_id',
        'bb_post_likes' => 'user_id',
        'integration_settings' => 'updated_by',
        'mc_cutting_plans' => 'finalized_by_user_id',
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column) && ! Schema::hasIndex($table, [$column])) {
                Schema::table($table, fn (Blueprint $t) => $t->index($column));
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $table => $column) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, [$column])) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex([$column]));
            }
        }
    }
};
