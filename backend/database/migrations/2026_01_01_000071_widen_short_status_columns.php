<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Colunas de situação curtas demais para valores que o código grava. O SQLite dos testes não
 * confere o tamanho do varchar, mas o PostgreSQL (ADR-061) recusa com "value too long":
 * - mc_quotes.status: changes_requested (17)
 * - mc_financial_transactions.status: renegotiated (12)
 * - mc_pos_sale_items.cut_status: cancelled (9)
 * - mc_order_payment_stages.status: cancelled (9)
 * - ride_promos.kind: ride_discount (13)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mc_quotes', fn (Blueprint $t) => $t->string('status', 20)->default('draft')->change());
        Schema::table('mc_financial_transactions', fn (Blueprint $t) => $t->string('status', 16)->default('open')->change());
        Schema::table('mc_pos_sale_items', fn (Blueprint $t) => $t->string('cut_status', 12)->nullable()->change());
        Schema::table('mc_order_payment_stages', fn (Blueprint $t) => $t->string('status', 12)->default('pending')->change());
        Schema::table('ride_promos', fn (Blueprint $t) => $t->string('kind', 16)->change());
    }

    public function down(): void
    {
        Schema::table('mc_quotes', fn (Blueprint $t) => $t->string('status', 12)->default('draft')->change());
        Schema::table('mc_financial_transactions', fn (Blueprint $t) => $t->string('status', 10)->default('open')->change());
        Schema::table('mc_pos_sale_items', fn (Blueprint $t) => $t->string('cut_status', 8)->nullable()->change());
        Schema::table('mc_order_payment_stages', fn (Blueprint $t) => $t->string('status', 8)->default('pending')->change());
        Schema::table('ride_promos', fn (Blueprint $t) => $t->string('kind', 12)->change());
    }
};
