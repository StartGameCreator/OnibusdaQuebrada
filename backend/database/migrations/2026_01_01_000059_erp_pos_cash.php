<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ERP/PDV Fase 2A (ADR-074): produtos e tabelas de preço, caixas, sessões e movimentos, vendas de balcão.
 * Produto é a camada de VENDA: chapa/ferragem aponta para mc_materials/mc_hardware (sem segundo cadastro técnico).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_price_tables', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('kind', 12)->default('retail');
            $t->boolean('is_default')->default(false);
            $t->boolean('active')->default(true);
            $t->date('valid_from')->nullable();
            $t->date('valid_until')->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'name']);
        });

        Schema::create('mc_products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('sku', 60);
            $t->string('barcode', 20)->nullable();
            $t->string('plu', 6)->nullable();
            $t->string('kind', 10)->default('good');
            $t->string('name', 160);
            $t->text('description')->nullable();
            $t->string('category', 60)->nullable();
            $t->string('subcategory', 60)->nullable();
            $t->string('brand', 60)->nullable();
            $t->string('manufacturer', 80)->nullable();
            $t->string('vendor_name', 120)->nullable();
            $t->string('unit', 8)->default('un');
            $t->foreignId('material_id')->nullable()->constrained('mc_materials')->nullOnDelete();
            $t->foreignId('hardware_id')->nullable()->constrained('mc_hardware')->nullOnDelete();
            $t->unsignedInteger('length_mm')->nullable();
            $t->unsignedInteger('width_mm')->nullable();
            $t->unsignedSmallInteger('thickness_mm')->nullable();
            $t->unsignedInteger('weight_g')->nullable();
            $t->string('color', 60)->nullable();
            $t->string('texture', 60)->nullable();
            $t->unsignedBigInteger('cost_cents')->nullable();
            $t->unsignedBigInteger('avg_cost_cents')->nullable();
            $t->unsignedBigInteger('price_cents')->default(0);
            $t->unsignedBigInteger('price_m2_cents')->nullable();
            $t->decimal('min_stock', 12, 3)->nullable();
            $t->decimal('max_stock', 12, 3)->nullable();
            $t->string('location', 60)->nullable();
            $t->json('fiscal')->nullable();
            $t->unsignedBigInteger('photo_media_id')->nullable();
            $t->boolean('track_stock')->default(false);
            $t->boolean('weighable')->default(false);
            $t->boolean('pos_visible')->default(true);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'sku']);
            $t->index(['workshop_id', 'barcode']);
            $t->index(['workshop_id', 'plu']);
            $t->index(['workshop_id', 'category', 'active']);
        });

        Schema::create('mc_product_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('price_table_id')->constrained('mc_price_tables')->cascadeOnDelete();
            $t->foreignId('product_id')->constrained('mc_products')->cascadeOnDelete();
            $t->unsignedBigInteger('price_cents');
            $t->timestamps();
            $t->unique(['price_table_id', 'product_id']);
        });

        Schema::create('mc_cash_registers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('branch_id')->nullable()->constrained('mc_branches')->nullOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained('mc_warehouses')->nullOnDelete();
            $t->string('name', 60);
            $t->string('code', 10);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
        });

        Schema::create('mc_cash_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('register_id')->constrained('mc_cash_registers')->cascadeOnDelete();
            $t->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('opened_at');
            $t->unsignedBigInteger('opening_cents')->default(0);
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->bigInteger('expected_cents')->nullable();
            $t->bigInteger('counted_cents')->nullable();
            $t->bigInteger('difference_cents')->nullable();
            $t->json('count_detail')->nullable();
            $t->json('summary')->nullable();
            $t->string('justification', 500)->nullable();
            $t->string('status', 8)->default('open');
            $t->timestamps();
            $t->index(['workshop_id', 'status']);
        });
        // um caixa só pode ter UMA sessão aberta (índice parcial: PostgreSQL e SQLite)
        DB::statement("CREATE UNIQUE INDEX mc_cash_sessions_one_open ON mc_cash_sessions (register_id) WHERE status = 'open'");

        Schema::create('mc_pos_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 20);
            $t->uuid('client_uuid');
            $t->foreignId('branch_id')->nullable()->constrained('mc_branches')->nullOnDelete();
            $t->foreignId('register_id')->nullable()->constrained('mc_cash_registers')->nullOnDelete();
            $t->foreignId('session_id')->nullable()->constrained('mc_cash_sessions')->nullOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('mc_customers')->nullOnDelete();
            $t->foreignId('price_table_id')->nullable()->constrained('mc_price_tables')->nullOnDelete();
            $t->foreignId('seller_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('operator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 12)->default('completed');
            $t->unsignedBigInteger('gross_cents')->default(0);
            $t->unsignedBigInteger('subtotal_cents')->default(0);
            $t->unsignedBigInteger('discount_cents')->default(0);
            $t->unsignedBigInteger('surcharge_cents')->default(0);
            $t->unsignedBigInteger('total_cents')->default(0);
            $t->unsignedBigInteger('paid_cents')->default(0);
            $t->unsignedBigInteger('change_cents')->default(0);
            $t->unsignedBigInteger('receivable_cents')->default(0);
            $t->unsignedBigInteger('cost_cents')->nullable();
            $t->string('notes', 500)->nullable();
            $t->json('draft')->nullable();
            $t->boolean('offline')->default(false);
            $t->timestamp('offline_created_at')->nullable();
            $t->json('sync_warnings')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('cancel_reason', 300)->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
            $t->unique(['workshop_id', 'client_uuid']);
            $t->index(['workshop_id', 'status', 'completed_at']);
        });

        Schema::create('mc_pos_sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained('mc_pos_sales')->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained('mc_products')->nullOnDelete();
            $t->foreignId('offcut_id')->nullable()->constrained('mc_material_offcuts')->nullOnDelete();
            $t->string('kind', 10);
            $t->string('description', 200);
            $t->string('unit', 8);
            $t->decimal('quantity', 12, 3);
            $t->unsignedBigInteger('unit_price_cents');
            $t->unsignedBigInteger('gross_cents');
            $t->unsignedBigInteger('discount_cents')->default(0);
            $t->unsignedBigInteger('total_cents');
            $t->unsignedBigInteger('cost_cents')->nullable();
            $t->json('spec')->nullable();
            $t->string('cut_status', 8)->nullable();
            $t->timestamp('cut_done_at')->nullable();
            $t->foreignId('cut_done_by')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedSmallInteger('position')->default(0);
            $t->index(['cut_status']);
        });

        Schema::create('mc_pos_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('sale_id')->constrained('mc_pos_sales')->cascadeOnDelete();
            $t->string('method', 12);
            $t->unsignedBigInteger('amount_cents');
            $t->string('status', 10)->default('confirmed');
            $t->string('confirmation', 10)->default('operator');
            $t->unsignedSmallInteger('installments')->default(1);
            $t->string('auth_code', 40)->nullable();
            $t->string('provider', 16)->default('manual');
            $t->string('provider_ref', 80)->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['workshop_id', 'method', 'status']);
        });

        Schema::create('mc_cash_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('session_id')->constrained('mc_cash_sessions')->cascadeOnDelete();
            $t->string('kind', 12);
            $t->string('method', 12)->default('cash');
            $t->bigInteger('amount_cents');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('sale_id')->nullable()->constrained('mc_pos_sales')->nullOnDelete();
            $t->foreignId('related_session_id')->nullable()->constrained('mc_cash_sessions')->nullOnDelete();
            $t->string('note', 300)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['session_id', 'method']);
        });

        Schema::table('mc_financial_transactions', function (Blueprint $t) {
            $t->foreignId('pos_sale_id')->nullable()->constrained('mc_pos_sales')->nullOnDelete();
            $t->unsignedSmallInteger('installment_number')->nullable();
        });
        Schema::table('mc_workshops', function (Blueprint $t) {
            $t->json('pos_settings')->nullable();
        });

        ForeignKeyIndexer::run(['mc_price_tables', 'mc_products', 'mc_product_prices', 'mc_cash_registers', 'mc_cash_sessions', 'mc_pos_sales', 'mc_pos_sale_items', 'mc_pos_payments', 'mc_cash_movements', 'mc_financial_transactions']);
    }

    public function down(): void
    {
        Schema::table('mc_workshops', function (Blueprint $t) {
            $t->dropColumn('pos_settings');
        });
        Schema::table('mc_financial_transactions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('pos_sale_id');
            $t->dropColumn('installment_number');
        });
        foreach (['mc_cash_movements', 'mc_pos_payments', 'mc_pos_sale_items', 'mc_pos_sales', 'mc_cash_sessions', 'mc_cash_registers', 'mc_product_prices', 'mc_products', 'mc_price_tables'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
