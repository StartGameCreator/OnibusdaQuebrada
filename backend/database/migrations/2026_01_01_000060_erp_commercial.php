<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ERP/PDV Fase 2B (ADR-075): cobranças Mercado Pago do PDV (Pix e Point pela API de Orders), trocas e devoluções,
 * crédito interno e vale-compra, CRM com funis e cliente completo (PF/PJ).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_pos_charges', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->uuid('sale_client_uuid');
            $t->foreignId('sale_id')->nullable()->constrained('mc_pos_sales')->nullOnDelete();
            $t->foreignId('register_id')->nullable()->constrained('mc_cash_registers')->nullOnDelete();
            $t->string('method', 12);
            $t->unsignedBigInteger('amount_cents');
            $t->string('status', 12)->default('pending');
            $t->string('status_detail', 40)->nullable();
            $t->string('external_reference', 64)->unique();
            $t->uuid('idempotency_key')->unique();
            $t->string('mp_order_id', 60)->nullable()->unique();
            $t->string('mp_payment_id', 60)->nullable();
            $t->string('terminal_id', 80)->nullable();
            $t->text('qr_code')->nullable();
            $t->longText('qr_code_base64')->nullable();
            $t->string('ticket_url', 500)->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('last_checked_at')->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['workshop_id', 'status']);
        });
        Schema::table('mc_cash_registers', function (Blueprint $t) {
            $t->string('mp_terminal_id', 80)->nullable();
        });

        Schema::create('mc_vouchers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('code', 16);
            $t->unsignedBigInteger('initial_cents');
            $t->unsignedBigInteger('balance_cents');
            $t->foreignId('customer_id')->nullable()->constrained('mc_customers')->nullOnDelete();
            $t->date('expires_on')->nullable();
            $t->string('status', 10)->default('active');
            $t->foreignId('origin_sale_id')->nullable()->constrained('mc_pos_sales')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
        });
        Schema::create('mc_customer_credits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('customer_id')->constrained('mc_customers')->cascadeOnDelete();
            $t->bigInteger('amount_cents');
            $t->string('kind', 12);
            $t->foreignId('pos_sale_id')->nullable()->constrained('mc_pos_sales')->nullOnDelete();
            $t->string('note', 300)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['customer_id']);
        });
        Schema::create('mc_pos_returns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('sale_id')->constrained('mc_pos_sales')->cascadeOnDelete();
            $t->string('refund_to', 14);
            $t->unsignedBigInteger('amount_cents');
            $t->string('reason', 300);
            $t->foreignId('session_id')->nullable()->constrained('mc_cash_sessions')->nullOnDelete();
            $t->foreignId('voucher_id')->nullable()->constrained('mc_vouchers')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->json('items');
            $t->timestamp('created_at')->useCurrent();
        });
        Schema::table('mc_pos_sale_items', function (Blueprint $t) {
            $t->decimal('returned_quantity', 12, 3)->default(0);
        });
        Schema::table('mc_pos_payments', function (Blueprint $t) {
            $t->foreignId('charge_id')->nullable()->constrained('mc_pos_charges')->nullOnDelete();
            $t->foreignId('voucher_id')->nullable()->constrained('mc_vouchers')->nullOnDelete();
        });

        // CRM (seção 13)
        Schema::table('mc_customers', function (Blueprint $t) {
            $t->string('person_type', 2)->default('pf');
            $t->text('document')->nullable();
            $t->string('document_masked', 24)->nullable();
            $t->text('address')->nullable();
            $t->string('contact_name', 120)->nullable();
            $t->json('preferences')->nullable();
        });
        Schema::create('mc_crm_pipelines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('name', 60);
            $t->boolean('is_default')->default(false);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['workshop_id', 'name']);
        });
        Schema::create('mc_crm_stages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pipeline_id')->constrained('mc_crm_pipelines')->cascadeOnDelete();
            $t->string('name', 60);
            $t->string('kind', 6)->default('open');
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('mc_crm_deals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('pipeline_id')->constrained('mc_crm_pipelines')->cascadeOnDelete();
            $t->foreignId('stage_id')->constrained('mc_crm_stages')->cascadeOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('mc_customers')->nullOnDelete();
            $t->foreignId('quote_request_id')->nullable()->constrained('mc_quote_requests')->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->string('title', 160);
            $t->unsignedBigInteger('value_cents')->nullable();
            $t->string('source', 12)->default('in_person');
            $t->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('expected_close_on')->nullable();
            $t->string('lost_reason', 300)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['workshop_id', 'pipeline_id', 'stage_id']);
        });
        Schema::create('mc_crm_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('deal_id')->nullable()->constrained('mc_crm_deals')->cascadeOnDelete();
            $t->foreignId('customer_id')->nullable()->constrained('mc_customers')->cascadeOnDelete();
            $t->string('kind', 10);
            $t->text('body');
            $t->timestamp('due_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['workshop_id', 'due_at']);
        });

        ForeignKeyIndexer::run(['mc_pos_charges', 'mc_vouchers', 'mc_customer_credits', 'mc_pos_returns', 'mc_pos_payments', 'mc_crm_pipelines', 'mc_crm_stages', 'mc_crm_deals', 'mc_crm_activities']);
    }

    public function down(): void
    {
        foreach (['mc_crm_activities', 'mc_crm_deals', 'mc_crm_stages', 'mc_crm_pipelines'] as $tb) {
            Schema::dropIfExists($tb);
        }
        Schema::table('mc_customers', function (Blueprint $t) {
            $t->dropColumn(['person_type', 'document', 'document_masked', 'address', 'contact_name', 'preferences']);
        });
        Schema::table('mc_pos_payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('charge_id');
            $t->dropConstrainedForeignId('voucher_id');
        });
        Schema::table('mc_pos_sale_items', function (Blueprint $t) {
            $t->dropColumn('returned_quantity');
        });
        foreach (['mc_pos_returns', 'mc_customer_credits', 'mc_vouchers'] as $tb) {
            Schema::dropIfExists($tb);
        }
        Schema::table('mc_cash_registers', function (Blueprint $t) {
            $t->dropColumn('mp_terminal_id');
        });
        Schema::dropIfExists('mc_pos_charges');
    }
};
