<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Barbeiros da Quebrada (ADR-088): marketplace de barbearias, agendamento, fila, caixa com comissão, avaliações,
 * feed de cortes, clientes e campanhas, e a loja de produtos masculinos integrada à Nuvemshop.
 * Valores em centavos; dados pessoais de quem não tem conta (nome/telefone de cliente avulso) criptografados no modelo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bb_shops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $t->string('slug', 80)->unique();
            $t->string('name', 120);
            $t->string('about', 1500)->nullable();
            $t->string('status', 12)->default('draft');              // draft | published | suspended
            $t->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();
            $t->string('neighborhood', 120)->nullable();
            $t->string('address', 200)->nullable();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('whatsapp', 20)->nullable();
            $t->string('instagram', 60)->nullable();
            $t->json('hours')->nullable();                           // Slots::normalizeWeek
            $t->json('booking')->nullable();                         // passo, antecedência, dias, sinal, cancelamento
            $t->boolean('queue_enabled')->default(false);
            $t->boolean('queue_open')->default(false);
            $t->string('logo_path', 200)->nullable();
            $t->string('cover_path', 200)->nullable();
            $t->decimal('rating_avg', 3, 2)->nullable();
            $t->unsignedInteger('rating_count')->default(0);
            $t->string('suspended_reason', 300)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'municipality_id']);
        });
        Schema::create('bb_shop_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->string('path', 200);                                 // base sem largura; arquivos {path}-{w}.webp
            $t->json('widths');
            $t->string('placeholder', 400)->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('bb_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('invited_email', 190)->nullable();
            $t->string('role', 12);                                  // owner | manager | barber | reception
            $t->string('status', 10)->default('active');             // invited | active | removed
            $t->string('display_name', 80);
            $t->string('bio', 400)->nullable();
            $t->string('photo_path', 200)->nullable();
            $t->boolean('takes_bookings')->default(true);
            $t->json('schedule')->nullable();                        // semana do barbeiro
            $t->unsignedSmallInteger('service_bp')->default(0);      // comissão em serviços (bp)
            $t->unsignedSmallInteger('product_bp')->default(0);      // comissão em produtos (bp)
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->unique(['shop_id', 'user_id']);
            $t->index(['shop_id', 'status']);
        });
        Schema::create('bb_services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('description', 300)->nullable();
            $t->string('category', 12)->default('corte');            // corte | barba | combo | quimica | estetica | outro
            $t->unsignedSmallInteger('duration_min');
            $t->unsignedInteger('price_cents');
            $t->boolean('price_from')->default(false);               // "a partir de"
            $t->unsignedSmallInteger('commission_bp')->nullable();   // sobrepõe a do barbeiro
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('bb_blocks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->foreignId('member_id')->nullable()->constrained('bb_members')->cascadeOnDelete();   // null = barbearia toda
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->string('reason', 120)->nullable();
            $t->timestamps();
            $t->index(['shop_id', 'starts_at']);
        });
        Schema::create('bb_appointments', function (Blueprint $t) {
            $t->id();
            $t->string('code', 16)->unique();                        // BB-XXXXXXXX
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->foreignId('member_id')->constrained('bb_members')->restrictOnDelete();
            $t->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('customer_name')->nullable();                   // cliente avulso (criptografado)
            $t->text('customer_phone')->nullable();                  // criptografado
            $t->string('source', 8)->default('online');              // online | panel
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->string('status', 16);                                // pending_payment | confirmed | in_service | done | cancelled | no_show
            $t->unsignedInteger('subtotal_cents');
            $t->unsignedInteger('discount_cents')->default(0);
            $t->unsignedInteger('total_cents');
            $t->unsignedInteger('deposit_cents')->default(0);
            $t->unsignedInteger('paid_cents')->default(0);
            $t->foreignId('coupon_id')->nullable();
            $t->string('notes', 300)->nullable();
            $t->timestamp('payment_expires_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancelled_by', 10)->nullable();              // customer | shop | system
            $t->string('cancel_reason', 200)->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->timestamps();
            $t->index(['member_id', 'starts_at']);
            $t->index(['shop_id', 'starts_at']);
            $t->index(['customer_user_id', 'starts_at']);
            $t->index(['status', 'payment_expires_at']);
        });
        Schema::create('bb_appointment_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('appointment_id')->constrained('bb_appointments')->cascadeOnDelete();
            $t->foreignId('service_id')->nullable()->constrained('bb_services')->nullOnDelete();
            $t->string('name', 80);
            $t->unsignedSmallInteger('duration_min');
            $t->unsignedInteger('price_cents');
        });
        Schema::create('bb_payment_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->unique()->constrained('bb_shops')->cascadeOnDelete();
            $t->string('provider', 16)->default('mercadopago');
            $t->string('mp_user_id', 40)->nullable();
            $t->text('access_token')->nullable();                    // criptografado
            $t->text('refresh_token')->nullable();                   // criptografado
            $t->string('public_key', 120)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->boolean('live_mode')->default(false);
            $t->string('status', 12)->default('connected');          // connected | expired | revoked
            $t->timestamp('connected_at')->nullable();
            $t->timestamps();
        });
        Schema::create('bb_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('appointment_id')->constrained('bb_appointments')->cascadeOnDelete();
            $t->string('kind', 10)->default('deposit');              // deposit | full
            $t->unsignedInteger('amount_cents');
            $t->string('status', 14)->default('created');            // created | pending | approved | rejected | refunded | cancelled
            $t->string('idempotency_key', 64)->unique();
            $t->string('preference_id', 80)->nullable();
            $t->string('mp_payment_id', 40)->nullable()->index();
            $t->string('checkout_url', 500)->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->timestamps();
        });
        Schema::create('bb_queue_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->date('day');
            $t->unsignedSmallInteger('number');
            $t->string('token', 32)->unique();                       // acompanhamento público sem login
            $t->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('customer_name');                               // criptografado
            $t->foreignId('service_id')->nullable()->constrained('bb_services')->nullOnDelete();
            $t->foreignId('preferred_member_id')->nullable()->constrained('bb_members')->nullOnDelete();
            $t->foreignId('member_id')->nullable()->constrained('bb_members')->nullOnDelete();
            $t->string('status', 10)->default('waiting');            // waiting | called | in_service | done | left
            $t->timestamp('called_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->unique(['shop_id', 'day', 'number']);
            $t->index(['shop_id', 'day', 'status']);
        });
        Schema::create('bb_shop_products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->string('name', 80);
            $t->unsignedInteger('price_cents');
            $t->integer('stock')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('bb_sales', function (Blueprint $t) {
            $t->id();
            $t->string('code', 16)->unique();                        // VD-XXXXXXXX
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->foreignId('appointment_id')->nullable()->constrained('bb_appointments')->nullOnDelete();
            $t->foreignId('queue_entry_id')->nullable()->constrained('bb_queue_entries')->nullOnDelete();
            $t->foreignId('customer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('customer_name')->nullable();                   // criptografado
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('method', 10);                                // dinheiro | pix | debito | credito | online | misto
            $t->unsignedInteger('subtotal_cents');
            $t->unsignedInteger('discount_cents')->default(0);
            $t->unsignedInteger('total_cents');
            $t->unsignedInteger('prepaid_cents')->default(0);        // sinal já pago online
            $t->foreignId('coupon_id')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('cancel_reason', 200)->nullable();
            $t->timestamps();
            $t->index(['shop_id', 'created_at']);
        });
        Schema::create('bb_sale_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sale_id')->constrained('bb_sales')->cascadeOnDelete();
            $t->string('kind', 8);                                   // service | product
            $t->foreignId('service_id')->nullable()->constrained('bb_services')->nullOnDelete();
            $t->foreignId('product_id')->nullable()->constrained('bb_shop_products')->nullOnDelete();
            $t->foreignId('member_id')->nullable()->constrained('bb_members')->nullOnDelete();
            $t->string('name', 80);
            $t->unsignedSmallInteger('qty')->default(1);
            $t->unsignedInteger('unit_cents');
            $t->unsignedInteger('total_cents');
            $t->unsignedInteger('discount_cents')->default(0);
            $t->unsignedInteger('net_cents');
            $t->unsignedSmallInteger('commission_bp')->default(0);
            $t->unsignedInteger('commission_cents')->default(0);
        });
        Schema::create('bb_cash_closings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->date('day');
            $t->json('totals');                                      // por forma de pagamento
            $t->unsignedInteger('expected_cash_cents');
            $t->unsignedInteger('counted_cash_cents');
            $t->integer('difference_cents');
            $t->string('notes', 300)->nullable();
            $t->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['shop_id', 'day']);
        });
        Schema::create('bb_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('appointment_id')->unique()->constrained('bb_appointments')->cascadeOnDelete();
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->foreignId('member_id')->nullable()->constrained('bb_members')->nullOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedTinyInteger('rating');
            $t->string('comment', 800)->nullable();
            $t->string('reply', 800)->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->unsignedSmallInteger('reports')->default(0);
            $t->boolean('hidden')->default(false);
            $t->timestamps();
            $t->index(['shop_id', 'hidden', 'created_at']);
        });
        Schema::create('bb_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('shop_id')->nullable()->constrained('bb_shops')->nullOnDelete();
            $t->foreignId('member_id')->nullable()->constrained('bb_members')->nullOnDelete();
            $t->foreignId('appointment_id')->nullable()->constrained('bb_appointments')->nullOnDelete();
            $t->boolean('verified')->default(false);                 // corte feito num atendimento concluído
            $t->string('path', 200);
            $t->json('widths');
            $t->unsignedSmallInteger('width')->default(0);
            $t->unsignedSmallInteger('height')->default(0);
            $t->string('placeholder', 400)->nullable();
            $t->string('caption', 600)->nullable();
            $t->json('tags')->nullable();
            $t->unsignedInteger('likes_count')->default(0);
            $t->unsignedInteger('comments_count')->default(0);
            $t->unsignedSmallInteger('reports')->default(0);
            $t->string('status', 10)->default('published');          // published | hidden | removed
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['shop_id', 'status', 'created_at']);
        });
        Schema::create('bb_post_likes', function (Blueprint $t) {
            $t->foreignId('post_id')->constrained('bb_posts')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->timestamp('created_at');
            $t->primary(['post_id', 'user_id']);
        });
        Schema::create('bb_post_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('post_id')->constrained('bb_posts')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('body', 500);
            $t->unsignedSmallInteger('reports')->default(0);
            $t->boolean('hidden')->default(false);
            $t->timestamps();
            $t->index(['post_id', 'created_at']);
        });
        Schema::create('bb_reports', function (Blueprint $t) {
            $t->id();
            $t->string('target_type', 10);                           // post | comment | review
            $t->unsignedBigInteger('target_id');
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('reason', 20);                                // ofensivo | spam | nao_e_corte | outro
            $t->string('details', 300)->nullable();
            $t->string('status', 10)->default('open');               // open | kept | removed
            $t->timestamps();
            $t->unique(['target_type', 'target_id', 'user_id']);
            $t->index(['status', 'created_at']);
        });
        Schema::create('bb_follows', function (Blueprint $t) {
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->boolean('offers')->default(false);                   // aceitou receber ofertas desta barbearia (LGPD)
            $t->timestamp('offers_at')->nullable();
            $t->timestamps();
            $t->primary(['shop_id', 'user_id']);
        });
        Schema::create('bb_campaigns', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->string('title', 80);
            $t->string('message', 500);
            $t->string('kind', 10);                                  // discount | product | news
            $t->json('audience');                                    // {type: all|inactive|service, days?, service_id?}
            $t->unsignedBigInteger('store_product_id')->nullable();  // produto da loja (Nuvemshop) divulgado
            $t->foreignId('coupon_id')->nullable();
            $t->string('status', 8)->default('draft');               // draft | sent
            $t->unsignedInteger('recipients')->default(0);
            $t->timestamp('sent_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['shop_id', 'sent_at']);
        });
        Schema::create('bb_coupons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shop_id')->constrained('bb_shops')->cascadeOnDelete();
            $t->string('code', 20);
            $t->string('kind', 8);                                   // percent | fixed
            $t->unsignedInteger('value');                            // bp ou centavos
            $t->unsignedInteger('min_cents')->default(0);
            $t->unsignedInteger('max_uses')->nullable();
            $t->unsignedSmallInteger('per_user')->default(1);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['shop_id', 'code']);
        });
        Schema::create('bb_coupon_uses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('coupon_id')->constrained('bb_coupons')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('appointment_id')->nullable()->constrained('bb_appointments')->cascadeOnDelete();
            $t->foreignId('sale_id')->nullable()->constrained('bb_sales')->cascadeOnDelete();
            $t->unsignedInteger('discount_cents');
            $t->timestamp('created_at');
        });
        Schema::create('bb_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('shop_id')->nullable()->constrained('bb_shops')->cascadeOnDelete();
            $t->foreignId('campaign_id')->nullable()->constrained('bb_campaigns')->cascadeOnDelete();
            $t->string('kind', 16);                                  // offer | appointment | review | system
            $t->string('title', 120);
            $t->string('body', 600);
            $t->string('link', 200)->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamp('created_at');
            $t->index(['user_id', 'read_at']);
            $t->unique(['user_id', 'campaign_id']);
        });
        Schema::create('bb_store_categories', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('remote_id')->unique();
            $t->unsignedBigInteger('parent_remote_id')->nullable();
            $t->string('name', 120);
            $t->string('handle', 160)->nullable();
            $t->timestamps();
        });
        Schema::create('bb_store_products', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('remote_id')->unique();
            $t->string('name', 200);
            $t->string('summary', 400)->nullable();
            $t->string('brand', 80)->nullable();
            $t->string('url', 500);                                  // canonical_url na Nuvemshop (checkout lá)
            $t->string('image_url', 500)->nullable();
            $t->unsignedInteger('price_cents')->nullable();
            $t->unsignedInteger('promo_cents')->nullable();
            $t->boolean('in_stock')->default(true);
            $t->json('category_ids')->nullable();                    // remote ids
            $t->string('tags', 400)->nullable();
            $t->boolean('featured')->default(false);                 // destaque escolhido pela plataforma
            $t->timestamp('remote_updated_at')->nullable();
            $t->timestamps();
            $t->index(['featured', 'in_stock']);
        });
        Schema::create('bb_integrations', function (Blueprint $t) {
            $t->id();
            $t->string('provider', 16)->unique();                    // nuvemshop
            $t->string('store_id', 40)->nullable();
            $t->text('access_token')->nullable();                    // criptografado
            $t->string('scope', 200)->nullable();
            $t->string('store_url', 200)->nullable();
            $t->timestamp('connected_at')->nullable();
            $t->timestamp('last_sync_at')->nullable();
            $t->string('last_error', 300)->nullable();
            $t->unsignedInteger('products_count')->default(0);
            $t->timestamps();
        });
        ForeignKeyIndexer::run(['bb_shops', 'bb_shop_photos', 'bb_members', 'bb_services', 'bb_blocks', 'bb_appointments', 'bb_appointment_items',
            'bb_payments', 'bb_queue_entries', 'bb_shop_products', 'bb_sales', 'bb_sale_items', 'bb_cash_closings', 'bb_reviews', 'bb_posts',
            'bb_post_comments', 'bb_reports', 'bb_campaigns', 'bb_coupons', 'bb_coupon_uses', 'bb_notices']);
    }

    public function down(): void
    {
        foreach (['bb_integrations', 'bb_store_products', 'bb_store_categories', 'bb_notices', 'bb_coupon_uses', 'bb_coupons', 'bb_campaigns', 'bb_follows',
            'bb_reports', 'bb_post_comments', 'bb_post_likes', 'bb_posts', 'bb_reviews', 'bb_cash_closings', 'bb_sale_items', 'bb_sales', 'bb_shop_products',
            'bb_queue_entries', 'bb_payments', 'bb_payment_accounts', 'bb_appointment_items', 'bb_appointments', 'bb_blocks', 'bb_services', 'bb_members',
            'bb_shop_photos', 'bb_shops'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
