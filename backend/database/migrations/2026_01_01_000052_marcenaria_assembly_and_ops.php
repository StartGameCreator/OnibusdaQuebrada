<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marceneiros (ADR-067): agenda de montagem (visita do tipo "assembly" ligada ao pedido) e índices de apoio
 * do quadro de produção, do estoque e do financeiro.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mc_visits', function (Blueprint $t) {
            $t->string('kind', 10)->default('technical')->after('workshop_id'); // technical | assembly
            $t->foreignId('order_id')->nullable()->after('quote_request_id')->constrained('mc_orders')->nullOnDelete();
        });
        Schema::table('mc_production_orders', function (Blueprint $t) {
            $t->index(['workshop_id', 'stage', 'position']);
        });
        Schema::table('mc_financial_transactions', function (Blueprint $t) {
            $t->index(['workshop_id', 'status', 'due_on']);
        });
        ForeignKeyIndexer::run(['mc_visits']);
    }

    public function down(): void
    {
        Schema::table('mc_financial_transactions', fn (Blueprint $t) => $t->dropIndex(['workshop_id', 'status', 'due_on']));
        Schema::table('mc_production_orders', fn (Blueprint $t) => $t->dropIndex(['workshop_id', 'stage', 'position']));
        Schema::table('mc_visits', function (Blueprint $t) {
            $t->dropConstrainedForeignId('order_id');
            $t->dropColumn('kind');
        });
    }
};
