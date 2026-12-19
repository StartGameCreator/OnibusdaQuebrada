<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marceneiros da Quebrada (ADR-063) — modelagem das fases 4 e 5: orçamentos versionados, pedidos, produção,
 * Mercado Pago por marcenaria (OAuth, split, webhooks idempotentes), comissões, assinaturas, avaliações
 * de serviços contratados, projetos digitais, fornecedores (cotações), estoque e financeiro.
 * Dinheiro sempre em centavos (inteiros); comissão em pontos-base (1% = 100).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mc_quotes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('project_id')->constrained('mc_projects')->cascadeOnDelete();
            $t->foreignId('project_version_id')->constrained('mc_project_versions');
            $t->string('number', 20);
            $t->unsignedSmallInteger('version')->default(1);
            $t->string('commercial_mode', 12);                // project_only | kit | full
            $t->string('status', 12)->default('draft');       // draft | sent | accepted | rejected | expired | superseded
            $t->date('valid_until');
            $t->unsignedBigInteger('subtotal_cents');
            $t->unsignedBigInteger('discount_cents')->default(0);
            $t->unsignedBigInteger('tax_cents')->default(0);
            $t->unsignedBigInteger('fees_cents')->default(0);
            $t->unsignedBigInteger('commission_cents')->default(0);
            $t->unsignedBigInteger('total_cents');
            $t->json('price_snapshot');                       // preços usados na emissão (materiais, ferragens, tabela do marceneiro, regras da plataforma)
            $t->text('notes')->nullable();
            $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('accepted_at')->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'number', 'version']);
        });

        Schema::create('mc_quote_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('quote_id')->constrained('mc_quotes')->cascadeOnDelete();
            $t->string('kind', 12);                           // sheet | material | hardware | edge | cutting | drilling | machining | finishing | labor | design | assembly | transport | travel | overhead | tax | fee | margin | discount
            $t->string('description', 200);
            $t->decimal('quantity', 12, 3);
            $t->string('unit', 8);
            $t->unsignedBigInteger('unit_price_cents');
            $t->bigInteger('total_cents');                    // desconto entra negativo
            $t->string('ref_type', 20)->nullable();
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->unsignedSmallInteger('position')->default(0);
        });

        Schema::create('mc_digital_products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('template_id')->nullable()->constrained('mc_furniture_templates')->nullOnDelete();
            $t->string('slug', 80)->unique();
            $t->string('title', 120);
            $t->text('description')->nullable();
            $t->unsignedInteger('price_cents');
            $t->string('license', 20)->default('pessoal');    // pessoal | comercial
            $t->json('files')->nullable();                    // caminhos privados (download por URL temporária)
            $t->boolean('customizable')->default(false);
            $t->string('status', 10)->default('draft');       // draft | published | suspended
            $t->unsignedInteger('sales_count')->default(0);
            $t->timestamps();
        });

        Schema::create('mc_orders', function (Blueprint $t) {
            $t->id();
            $t->string('code', 14)->unique();
            $t->foreignId('workshop_id')->constrained('mc_workshops');   // um pedido = um vendedor (separação por vendedor)
            $t->foreignId('customer_user_id')->constrained('users');
            $t->foreignId('project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->foreignId('quote_id')->nullable()->constrained('mc_quotes')->nullOnDelete();
            $t->string('kind', 12);                           // custom | kit | project_only | digital
            $t->string('status', 16)->default('awaiting_payment'); // awaiting_payment | paid | in_production | ready | in_transit | assembling | completed | cancelled | refunded
            $t->unsignedBigInteger('subtotal_cents');
            $t->unsignedBigInteger('total_cents');
            $t->unsignedBigInteger('commission_cents')->default(0);
            $t->string('currency', 3)->default('BRL');
            $t->text('delivery_address')->nullable();         // criptografado
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->index(['workshop_id', 'status']);
            $t->index(['customer_user_id', 'created_at']);
        });

        Schema::create('mc_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('mc_orders')->cascadeOnDelete();
            $t->string('kind', 12);
            $t->string('description', 200);
            $t->decimal('quantity', 12, 3);
            $t->unsignedBigInteger('unit_price_cents');
            $t->unsignedBigInteger('total_cents');
            $t->foreignId('digital_product_id')->nullable()->constrained('mc_digital_products')->nullOnDelete();
        });

        Schema::create('mc_production_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->constrained('mc_orders')->nullOnDelete();
            $t->foreignId('project_id')->nullable()->constrained('mc_projects')->nullOnDelete();
            $t->string('code', 16);
            $t->string('stage', 16)->default('backlog');      // backlog | cutting | edging | drilling | assembly_prep | finishing | ready | delivered (Kanban)
            $t->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->date('due_on')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->string('notes', 500)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['workshop_id', 'code']);
        });

        // Mercado Pago da marcenaria (OAuth oficial; tokens criptografados; renovação automática)
        Schema::create('mc_payment_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->unique()->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('provider', 12)->default('mercadopago');
            $t->string('mp_user_id', 40)->nullable();
            $t->text('access_token')->nullable();
            $t->text('refresh_token')->nullable();
            $t->string('public_key', 120)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->boolean('live_mode')->default(false);
            $t->string('status', 12)->default('none');        // none | connected | expired | revoked
            $t->timestamp('connected_at')->nullable();
            $t->timestamps();
        });

        Schema::create('mc_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('mc_orders')->cascadeOnDelete();
            $t->foreignId('workshop_id')->constrained('mc_workshops');
            $t->string('provider', 12)->default('mercadopago');
            $t->string('provider_payment_id', 40)->nullable()->unique();
            $t->string('preference_id', 80)->nullable();
            $t->uuid('idempotency_key')->unique();
            $t->string('method', 16)->nullable();             // pix | credit_card | debit_card | boleto
            $t->string('status', 16)->default('pending');     // pending | approved | in_process | rejected | refunded | cancelled | charged_back
            $t->unsignedBigInteger('amount_cents');
            $t->unsignedBigInteger('fee_cents')->default(0);
            $t->unsignedBigInteger('marketplace_fee_cents')->default(0);
            $t->unsignedBigInteger('net_cents')->default(0);
            $t->unsignedSmallInteger('installments')->default(1);
            $t->json('provider_data')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
            $t->index(['workshop_id', 'status']);
        });

        Schema::create('mc_payment_webhooks', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 12)->default('mercadopago');
            $t->string('request_id', 80)->unique();           // x-request-id: notificação duplicada é ignorada
            $t->string('topic', 30);
            $t->string('resource_id', 60)->nullable();
            $t->boolean('signature_valid')->default(false);
            $t->json('payload');
            $t->timestamp('processed_at')->nullable();
            $t->string('error', 300)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('mc_commissions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained('mc_payments')->cascadeOnDelete();
            $t->foreignId('order_id')->constrained('mc_orders');
            $t->foreignId('workshop_id')->constrained('mc_workshops');
            $t->unsignedInteger('rate_bp');                   // pontos-base (vem de mc_settings, nunca fixo no código)
            $t->unsignedBigInteger('amount_cents');
            $t->string('status', 10)->default('pending');     // pending | collected | refunded
            $t->timestamps();
        });

        Schema::create('mc_refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained('mc_payments')->cascadeOnDelete();
            $t->string('provider_refund_id', 40)->nullable()->unique();
            $t->unsignedBigInteger('amount_cents');
            $t->string('reason', 200)->nullable();
            $t->string('status', 12)->default('requested');   // requested | approved | rejected
            $t->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('mc_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('plan_id')->constrained('mc_plans');
            $t->string('status', 12)->default('active');      // trial | active | past_due | cancelled
            $t->unsignedInteger('price_cents');
            $t->timestamp('started_at');
            $t->timestamp('ends_at')->nullable();
            $t->string('provider_ref', 80)->nullable();
            $t->timestamps();
        });

        // Avaliação só de serviço contratado: uma por pedido concluído
        Schema::create('mc_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('order_id')->unique()->constrained('mc_orders')->cascadeOnDelete();
            $t->foreignId('customer_user_id')->constrained('users');
            $t->unsignedTinyInteger('rating');
            $t->unsignedTinyInteger('quality')->nullable();
            $t->unsignedTinyInteger('punctuality')->nullable();
            $t->unsignedTinyInteger('communication')->nullable();
            $t->text('comment')->nullable();
            $t->text('reply')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->string('status', 10)->default('published');   // published | hidden
            $t->timestamps();
            $t->index(['workshop_id', 'status']);
        });

        Schema::create('mc_warranties', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('order_id')->constrained('mc_orders')->cascadeOnDelete();
            $t->date('starts_on');
            $t->date('ends_on');
            $t->text('terms')->nullable();
            $t->string('status', 10)->default('active');      // active | claimed | expired
            $t->timestamps();
        });

        // Cotação com fornecedores a partir da lista de materiais
        Schema::create('mc_rfqs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('project_version_id')->nullable()->constrained('mc_project_versions')->nullOnDelete();
            $t->json('items');
            $t->string('status', 10)->default('open');        // open | closed
            $t->timestamp('closes_at')->nullable();
            $t->timestamps();
        });

        Schema::create('mc_rfq_responses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('rfq_id')->constrained('mc_rfqs')->cascadeOnDelete();
            $t->foreignId('supplier_id')->constrained('mc_suppliers')->cascadeOnDelete();
            $t->json('items');                                // preço e disponibilidade por item
            $t->unsignedBigInteger('total_cents');
            $t->unsignedSmallInteger('delivery_days')->nullable();
            $t->date('valid_until')->nullable();
            $t->timestamps();
            $t->unique(['rfq_id', 'supplier_id']);
        });

        Schema::create('mc_inventory', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('item_type', 10);                      // material | hardware
            $t->unsignedBigInteger('item_id');
            $t->decimal('quantity', 12, 3)->default(0);
            $t->string('unit', 6);
            $t->decimal('min_quantity', 12, 3)->nullable();
            $t->string('location', 60)->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'item_type', 'item_id']);
        });

        Schema::create('mc_inventory_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inventory_id')->constrained('mc_inventory')->cascadeOnDelete();
            $t->string('kind', 10);                           // in | out | adjust | reserve | release
            $t->decimal('quantity', 12, 3);
            $t->string('ref_type', 20)->nullable();
            $t->unsignedBigInteger('ref_id')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note', 200)->nullable();
            $t->timestamp('created_at')->useCurrent();
        });

        Schema::create('mc_financial_transactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('kind', 10);                           // receivable | payable
            $t->string('category', 30);
            $t->string('description', 200);
            $t->unsignedBigInteger('amount_cents');
            $t->date('due_on');
            $t->date('paid_on')->nullable();
            $t->string('status', 10)->default('open');        // open | paid | cancelled
            $t->string('counterparty', 120)->nullable();
            $t->foreignId('order_id')->nullable()->constrained('mc_orders')->nullOnDelete();
            $t->foreignId('payment_id')->nullable()->constrained('mc_payments')->nullOnDelete();
            $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['workshop_id', 'kind', 'due_on']);
        });

        ForeignKeyIndexer::run(['mc_quotes', 'mc_quote_items', 'mc_digital_products', 'mc_orders', 'mc_order_items', 'mc_production_orders', 'mc_payment_accounts', 'mc_payments',
            'mc_commissions', 'mc_refunds', 'mc_subscriptions', 'mc_reviews', 'mc_warranties', 'mc_rfqs', 'mc_rfq_responses', 'mc_inventory', 'mc_inventory_movements',
            'mc_financial_transactions']);
    }

    public function down(): void
    {
        foreach (['mc_financial_transactions', 'mc_inventory_movements', 'mc_inventory', 'mc_rfq_responses', 'mc_rfqs', 'mc_warranties', 'mc_reviews', 'mc_subscriptions',
            'mc_refunds', 'mc_commissions', 'mc_payment_webhooks', 'mc_payments', 'mc_payment_accounts', 'mc_production_orders', 'mc_order_items', 'mc_orders',
            'mc_digital_products', 'mc_quote_items', 'mc_quotes'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
