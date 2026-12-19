<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP Fase 3 (ADR-076): chapas individuais com reserva exclusiva, sobras com custo atribuído, inventário,
 * fornecedores da marcenaria, pedidos de compra, recebimento com conferência (NF-e), devoluções.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------------- compras (antes das chapas: a chapa guarda o recebimento de origem)
        Schema::create('mc_vendors', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('supplier_id')->nullable()->constrained('mc_suppliers')->nullOnDelete();
            $t->string('name', 160);
            $t->text('document')->nullable();
            $t->string('document_masked', 24)->nullable();
            $t->string('document_hash', 64)->nullable();
            $t->string('contact_name', 120)->nullable();
            $t->text('phone')->nullable();
            $t->text('email')->nullable();
            $t->string('city', 80)->nullable();
            $t->string('payment_terms', 120)->nullable();
            $t->unsignedSmallInteger('lead_time_days')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedInteger('rating_sum')->default(0);
            $t->unsignedInteger('rating_count')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['workshop_id', 'document_hash']);
        });
        Schema::create('mc_vendor_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_id')->constrained('mc_vendors')->cascadeOnDelete();
            $t->string('vendor_code', 60);
            $t->string('item_type', 10);
            $t->unsignedBigInteger('item_id');
            $t->decimal('conversion', 12, 4)->default(1);
            $t->timestamps();
            $t->unique(['vendor_id', 'vendor_code']);
        });
        Schema::create('mc_vendor_prices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('vendor_id')->constrained('mc_vendors')->cascadeOnDelete();
            $t->string('item_type', 10);
            $t->unsignedBigInteger('item_id');
            $t->unsignedBigInteger('unit_cost_cents');
            $t->string('source', 10);
            $t->unsignedBigInteger('source_id')->nullable();
            $t->timestamp('recorded_at');
            $t->index(['workshop_id', 'item_type', 'item_id', 'recorded_at']);
        });
        Schema::create('mc_purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 20);
            $t->foreignId('vendor_id')->constrained('mc_vendors');
            $t->foreignId('warehouse_id')->nullable()->constrained('mc_warehouses')->nullOnDelete();
            $t->string('status', 16)->default('draft');
            $t->unsignedBigInteger('total_cents')->default(0);
            $t->date('expected_on')->nullable();
            $t->unsignedSmallInteger('installments')->default(1);
            $t->unsignedSmallInteger('first_due_days')->default(30);
            $t->text('notes')->nullable();
            $t->json('origin')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
            $t->index(['workshop_id', 'status']);
        });
        Schema::create('mc_purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained('mc_purchase_orders')->cascadeOnDelete();
            $t->string('item_type', 10);
            $t->unsignedBigInteger('item_id');
            $t->string('description', 200);
            $t->string('unit', 8);
            $t->decimal('quantity', 12, 3);
            $t->decimal('received_quantity', 12, 3)->default(0);
            $t->unsignedBigInteger('unit_cost_cents');
            $t->unsignedBigInteger('total_cents');
        });
        Schema::create('mc_purchase_receipts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 20);
            $t->foreignId('purchase_order_id')->nullable()->constrained('mc_purchase_orders')->nullOnDelete();
            $t->foreignId('vendor_id')->constrained('mc_vendors');
            $t->foreignId('warehouse_id')->nullable()->constrained('mc_warehouses')->nullOnDelete();
            $t->string('nfe_key', 44)->nullable();
            $t->string('nfe_number', 20)->nullable();
            $t->unsignedBigInteger('total_cents');
            $t->unsignedTinyInteger('rating_delivery')->nullable();
            $t->unsignedTinyInteger('rating_quality')->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('received_at');
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
            $t->index(['workshop_id', 'nfe_key']);
        });
        Schema::create('mc_purchase_receipt_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('receipt_id')->constrained('mc_purchase_receipts')->cascadeOnDelete();
            $t->foreignId('po_item_id')->nullable()->constrained('mc_purchase_order_items')->nullOnDelete();
            $t->string('item_type', 10);
            $t->unsignedBigInteger('item_id');
            $t->string('description', 200);
            $t->decimal('quantity', 12, 3);
            $t->decimal('rejected_quantity', 12, 3)->default(0);
            $t->decimal('returned_quantity', 12, 3)->default(0);
            $t->unsignedBigInteger('unit_cost_cents');
            $t->string('lot', 40)->nullable();
            $t->string('note', 200)->nullable();
        });
        Schema::create('mc_purchase_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('receipt_id')->constrained('mc_purchase_receipts')->cascadeOnDelete();
            $t->unsignedBigInteger('amount_cents');
            $t->string('reason', 300);
            $t->json('items');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });

        // ---------------------------------------------------------------- chapas individuais (seção 17)
        Schema::create('mc_sheets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 20)->nullable(); // gerado depois de criar (CH-000001)
            $t->foreignId('material_id')->constrained('mc_materials');
            $t->string('manufacturer', 80)->nullable();
            $t->string('color', 60)->nullable();
            $t->unsignedSmallInteger('thickness_mm');
            $t->unsignedInteger('length_mm');
            $t->unsignedInteger('width_mm');
            $t->string('grain', 8)->default('none');
            $t->string('lot', 40)->nullable();
            $t->unsignedBigInteger('cost_cents')->nullable();
            $t->unsignedBigInteger('consumed_cost_cents')->nullable();
            $t->foreignId('warehouse_id')->nullable()->constrained('mc_warehouses')->nullOnDelete();
            $t->string('location', 60)->nullable();
            $t->string('status', 12)->default('available');
            $t->foreignId('reserved_project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->foreignId('reserved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reserved_at')->nullable();
            $t->foreignId('cutting_sheet_id')->nullable()->constrained('mc_cutting_sheets')->nullOnDelete();
            $t->foreignId('receipt_id')->nullable()->constrained('mc_purchase_receipts')->nullOnDelete();
            $t->string('notes', 300)->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
            $t->index(['workshop_id', 'material_id', 'status']);
        });
        Schema::create('mc_sheet_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sheet_id')->nullable()->constrained('mc_sheets')->cascadeOnDelete();
            $t->foreignId('offcut_id')->nullable()->constrained('mc_material_offcuts')->cascadeOnDelete();
            $t->string('kind', 12);
            $t->string('from_status', 12)->nullable();
            $t->string('to_status', 12)->nullable();
            $t->foreignId('project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->foreignId('from_warehouse_id')->nullable()->constrained('mc_warehouses')->nullOnDelete();
            $t->foreignId('to_warehouse_id')->nullable()->constrained('mc_warehouses')->nullOnDelete();
            $t->string('note', 300)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::table('mc_material_offcuts', function (Blueprint $t) {
            $t->string('code', 20)->nullable();
            $t->string('grain', 8)->default('none');
            $t->foreignId('warehouse_id')->nullable()->constrained('mc_warehouses')->nullOnDelete();
            $t->unsignedBigInteger('cost_cents')->nullable();
            $t->string('condition', 10)->default('good');
            $t->foreignId('source_project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->foreignId('source_sheet_id')->nullable()->constrained('mc_sheets')->nullOnDelete();
            $t->foreignId('used_plan_id')->nullable()->constrained('mc_cutting_plans')->nullOnDelete();
            $t->boolean('marketplace_listed')->default(false);
            $t->unsignedBigInteger('price_cents')->nullable();
            $t->timestamp('discarded_at')->nullable();
            $t->string('discard_reason', 300)->nullable();
        });
        Schema::table('mc_inventory', function (Blueprint $t) {
            $t->unsignedBigInteger('avg_cost_cents')->nullable();
        });

        // ---------------------------------------------------------------- inventário (contagem)
        Schema::create('mc_stock_counts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('warehouse_id')->nullable()->constrained('mc_warehouses')->nullOnDelete();
            $t->string('status', 8)->default('open');
            $t->string('note', 300)->nullable();
            $t->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
        });
        Schema::create('mc_stock_count_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('count_id')->constrained('mc_stock_counts')->cascadeOnDelete();
            $t->foreignId('inventory_id')->constrained('mc_inventory')->cascadeOnDelete();
            $t->decimal('expected', 12, 3);
            $t->decimal('counted', 12, 3)->nullable();
            $t->unique(['count_id', 'inventory_id']);
        });

        ForeignKeyIndexer::run(['mc_vendors', 'mc_vendor_items', 'mc_vendor_prices', 'mc_purchase_orders', 'mc_purchase_order_items', 'mc_purchase_receipts', 'mc_purchase_receipt_items',
            'mc_purchase_returns', 'mc_sheets', 'mc_sheet_events', 'mc_material_offcuts', 'mc_stock_counts', 'mc_stock_count_items']);
    }

    public function down(): void
    {
        Schema::dropIfExists('mc_stock_count_items');
        Schema::dropIfExists('mc_stock_counts');
        Schema::table('mc_inventory', function (Blueprint $t) {
            $t->dropColumn('avg_cost_cents');
        });
        Schema::table('mc_material_offcuts', function (Blueprint $t) {
            $t->dropConstrainedForeignId('warehouse_id');
            $t->dropConstrainedForeignId('source_project_id');
            $t->dropConstrainedForeignId('source_sheet_id');
            $t->dropConstrainedForeignId('used_plan_id');
            $t->dropColumn(['code', 'grain', 'cost_cents', 'condition', 'marketplace_listed', 'price_cents', 'discarded_at', 'discard_reason']);
        });
        foreach (['mc_sheet_events', 'mc_sheets', 'mc_purchase_returns', 'mc_purchase_receipt_items', 'mc_purchase_receipts', 'mc_purchase_order_items', 'mc_purchase_orders',
            'mc_vendor_prices', 'mc_vendor_items', 'mc_vendors'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
