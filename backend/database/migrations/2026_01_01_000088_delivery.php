<?php

use App\Domains\Delivery\Support\DlRegion;
use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Delivery Food da Quebrada (ADR-107): estabelecimentos, cardápio, pedidos, pagamento por loja (Mercado Pago de cada
 * uma), entregas, entregadores, cupons, avaliações, fidelidade e acerto de comissão. Dinheiro em centavos, distância em
 * metros, percentual em pontos-base. O pedido guarda a fotografia dos preços, dos nomes e das condições da compra.
 */
return new class extends Migration
{
    /** nome, ícone, exige licença conferida pela equipe */
    private const CATEGORIES = [
        ['Restaurantes', 'utensils', false], ['Pizzarias', 'pizza', false], ['Hamburguerias', 'burger', false], ['Lanchonetes', 'sandwich', false], ['Marmitarias', 'soup', false], ['Comida japonesa', 'fish', false],
        ['Comida brasileira', 'pot', false], ['Padarias', 'croissant', false], ['Docerias', 'cake', false], ['Sorveterias', 'icecream', false], ['Açougues', 'beef', false], ['Mercados', 'cart', false],
        ['Hortifrutis', 'apple', false], ['Bebidas', 'cup', false], ['Conveniências', 'store', false], ['Pet shops', 'paw', false], ['Farmácias', 'pill', true],
    ];

    private const TABLES = ['dl_settings', 'dl_categories', 'dl_cities', 'dl_plans', 'dl_stores', 'dl_store_category', 'dl_members', 'dl_zones', 'dl_sections', 'dl_products', 'dl_option_groups', 'dl_options', 'dl_addresses',
        'dl_payment_accounts', 'dl_coupons', 'dl_promotions', 'dl_couriers', 'dl_courier_docs', 'dl_store_couriers', 'dl_orders', 'dl_order_items', 'dl_order_events', 'dl_payments', 'dl_payment_events', 'dl_coupon_uses',
        'dl_deliveries', 'dl_delivery_offers', 'dl_commission_rules', 'dl_subscriptions', 'dl_ledger', 'dl_reviews', 'dl_reports', 'dl_favorites', 'dl_loyalty', 'dl_tickets', 'dl_ticket_messages', 'dl_notices', 'dl_push', 'dl_metrics', 'dl_banners'];

    public function up(): void
    {
        // Parâmetros gerais, editados pelo painel com auditoria (DlSettings tem os nomes e os limites)
        Schema::create('dl_settings', function (Blueprint $t) {
            $t->string('key', 40)->primary();
            $t->json('value')->nullable();
            $t->timestamps();
        });
        Schema::create('dl_categories', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->string('name', 60);
            $t->string('icon', 24)->default('utensils');
            $t->boolean('regulated')->default(false);                // só entra no ar com licença conferida (farmácia)
            $t->unsignedSmallInteger('position')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        foreach (self::CATEGORIES as $i => [$name, $icon, $reg]) {
            DB::table('dl_categories')->insert(['slug' => Str::slug($name), 'name' => $name, 'icon' => $icon, 'regulated' => $reg, 'position' => $i + 1, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Cidades atendidas: só pelo painel, nunca no código
        Schema::create('dl_cities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('municipality_id')->unique()->constrained('municipalities')->cascadeOnDelete();
            $t->string('intro', 600)->nullable();
            $t->boolean('active')->default(true);
            $t->boolean('courier_network')->default(false);          // a rede de entregadores da plataforma atende aqui
            $t->json('courier_rule')->nullable();                    // ganho do entregador da rede: {base_cents, per_km_cents, min_cents}
            $t->json('fee_limits')->nullable();                      // limites para a taxa das lojas: {min_cents, max_cents, max_radius_km}
            $t->json('hidden_categories')->nullable();               // categorias que não aparecem nesta cidade
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('dl_plans', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('description', 600)->nullable();
            $t->unsignedInteger('monthly_cents')->default(0);
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('dl_stores', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $t->foreignId('main_category_id')->nullable()->constrained('dl_categories')->nullOnDelete();
            $t->foreignId('plan_id')->nullable()->constrained('dl_plans')->nullOnDelete();
            $t->string('slug', 210)->unique();
            $t->string('name', 120);
            $t->text('legal_name')->nullable();                      // criptografados: só a loja e a equipe
            $t->text('responsible_name')->nullable();
            $t->text('document')->nullable();
            $t->string('document_hash', 64)->nullable()->index();
            $t->text('email')->nullable();
            $t->string('phone', 20)->nullable();                     // público
            $t->string('whatsapp', 20)->nullable();                  // só pelo redirecionamento
            $t->string('about', 1500)->nullable();
            $t->string('address', 200)->nullable();
            $t->string('address_number', 20)->nullable();
            $t->string('complement', 100)->nullable();
            $t->string('neighborhood', 120)->nullable();
            $t->string('zip', 8)->nullable();
            $t->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();
            $t->decimal('lat', 10, 7)->nullable();
            $t->decimal('lng', 10, 7)->nullable();
            $t->string('timezone', 40)->default('America/Sao_Paulo');
            $t->json('hours')->nullable();
            $t->string('logo_path', 200)->nullable();
            $t->string('cover_path', 200)->nullable();
            $t->json('cover_widths')->nullable();
            $t->string('status', 12)->default('draft');              // draft | pending | reviewing | approved | rejected | suspended
            $t->string('review_note', 400)->nullable();
            $t->string('license_note', 200)->nullable();             // o que a equipe conferiu na licença (categoria regulada)
            $t->timestamp('license_verified_at')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->boolean('paused')->default(false);                   // a loja parou de receber pedidos
            $t->timestamp('paused_until')->nullable();
            $t->boolean('pickup')->default(true);
            $t->boolean('delivers')->default(false);
            $t->string('delivery_mode', 10)->default('own');         // own | network
            $t->json('freight')->nullable();                         // Engine\Freight
            $t->unsignedInteger('min_order_cents')->default(0);
            $t->unsignedSmallInteger('prep_min')->default(20);       // minutos de preparo, informados pela loja
            $t->unsignedSmallInteger('prep_max')->default(40);
            $t->unsignedSmallInteger('max_open_orders')->nullable(); // capacidade; null = sem limite
            $t->boolean('auto_accept')->default(false);
            $t->boolean('online_payment')->default(false);           // cobra pela conta Mercado Pago da própria loja
            $t->json('door_payments')->nullable();                   // cash | card | pix, pagos na entrega ou na retirada
            $t->json('loyalty')->nullable();                         // {enabled, points_per_real, reward_points, reward_cents}
            $t->unsignedSmallInteger('rating_avg')->nullable();      // centésimos
            $t->unsignedInteger('rating_count')->default(0);
            $t->unsignedInteger('sold_count')->default(0);           // pedidos concluídos
            $t->timestamp('featured_until')->nullable();             // destaque pago, sempre "Patrocinado"
            $t->timestamps();
            $t->softDeletes();
            $t->index(['status', 'municipality_id']);
            $t->index(['lat', 'lng']);
        });
        Schema::create('dl_store_category', function (Blueprint $t) {
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('category_id')->constrained('dl_categories')->cascadeOnDelete();
            $t->primary(['store_id', 'category_id']);
        });
        Schema::create('dl_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('invited_email', 190);
            $t->string('role', 10);                                  // owner | manager | attendant | cashier | kitchen | dispatch
            $t->string('status', 10)->default('invited');            // invited | active
            $t->timestamps();
            $t->unique(['store_id', 'invited_email']);
            $t->index(['user_id', 'status']);
        });
        Schema::create('dl_zones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('municipality_id')->constrained('municipalities')->cascadeOnDelete();
            $t->string('neighborhood', 120);
            $t->string('neighborhood_key', 120);                     // sem acento, para comparar com o endereço do cliente
            $t->unsignedInteger('fee_cents')->default(0);
            $t->boolean('blocked')->default(false);                  // a loja não entrega neste bairro
            $t->timestamps();
            $t->unique(['store_id', 'municipality_id', 'neighborhood_key']);
        });

        // ------------------------------------------------------------------ cardápio
        Schema::create('dl_sections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->string('name', 80);
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('dl_products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('section_id')->nullable()->constrained('dl_sections')->nullOnDelete();
            $t->string('kind', 10)->default('simple');               // simple | combo
            $t->string('name', 120);
            $t->string('description', 800)->nullable();
            $t->string('sku', 40)->nullable();
            $t->unsignedInteger('price_cents');
            $t->unsignedInteger('promo_cents')->nullable();
            $t->timestamp('promo_until')->nullable();
            $t->unsignedSmallInteger('prep_min')->nullable();
            $t->unsignedSmallInteger('max_qty')->nullable();         // por pedido
            $t->boolean('allow_note')->default(true);
            $t->boolean('adults_only')->default(false);              // bebida alcoólica e cigarro: 18+
            $t->boolean('track_stock')->default(false);
            $t->integer('stock')->default(0);
            $t->string('photo_path', 200)->nullable();
            $t->boolean('active')->default(true);
            $t->boolean('sold_out')->default(false);
            $t->boolean('hidden')->default(false);                   // tirado do ar pela equipe
            $t->unsignedInteger('sold_count')->default(0);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['store_id', 'active']);
        });
        Schema::create('dl_option_groups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained('dl_products')->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('kind', 10)->default('addon');                // variation | addon | flavor | combo
            $t->unsignedTinyInteger('min')->default(0);              // acima de zero = obrigatório
            $t->unsignedTinyInteger('max')->default(1);
            $t->string('pricing', 8)->default('sum');                // sum | max | average (sabores de pizza)
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('dl_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('group_id')->constrained('dl_option_groups')->cascadeOnDelete();
            $t->string('name', 100);
            $t->unsignedInteger('price_cents')->default(0);
            $t->unsignedTinyInteger('max_qty')->default(1);
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('dl_addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('label', 40)->default('Casa');
            $t->text('street');                                      // criptografados
            $t->text('number');
            $t->text('complement')->nullable();
            $t->text('reference')->nullable();
            $t->string('neighborhood', 120);
            $t->foreignId('municipality_id')->constrained('municipalities')->restrictOnDelete();
            $t->string('zip', 8)->nullable();
            $t->text('point');                                       // lat,lng criptografados
            $t->boolean('is_main')->default(false);
            $t->timestamps();
            $t->index(['user_id', 'is_main']);
        });

        // ------------------------------------------------------------------ dinheiro: a conta é sempre da loja
        Schema::create('dl_payment_accounts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->unique()->constrained('dl_stores')->cascadeOnDelete();
            $t->string('mp_user_id', 40)->nullable()->index();
            $t->text('access_token')->nullable();                    // criptografados
            $t->text('refresh_token')->nullable();
            $t->string('public_key', 120)->nullable();
            $t->boolean('live_mode')->default(false);
            $t->string('status', 12)->default('connected');          // connected | expired | disconnected
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('connected_at')->nullable();
            $t->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('dl_coupons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->nullable()->constrained('dl_stores')->cascadeOnDelete();     // null = da plataforma
            $t->foreignId('category_id')->nullable()->constrained('dl_categories')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();           // cupom de uma pessoa
            $t->string('code', 30);
            $t->string('title', 100);
            $t->string('kind', 14);                                  // percent | fixed | free_delivery
            $t->unsignedInteger('value')->default(0);                // pontos-base ou centavos
            $t->unsignedInteger('min_cents')->default(0);
            $t->unsignedInteger('max_discount_cents')->nullable();
            $t->boolean('first_order')->default(false);
            $t->unsignedInteger('total_limit')->nullable();
            $t->unsignedSmallInteger('per_user')->default(1);
            $t->unsignedInteger('used')->default(0);
            $t->boolean('stackable')->default(false);                // soma com promoção automática e fidelidade
            $t->unsignedSmallInteger('platform_share_bp')->default(0);   // parte do desconto paga pela plataforma
            $t->boolean('listed')->default(true);                    // aparece em "Cupons disponíveis"
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('code');
            $t->index(['store_id', 'active']);
        });
        Schema::create('dl_promotions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->string('name', 100);
            $t->string('kind', 14);                                  // percent | fixed | free_delivery
            $t->unsignedInteger('value')->default(0);
            $t->unsignedInteger('min_cents')->default(0);
            $t->json('product_ids')->nullable();                     // null = pedido inteiro
            $t->json('days')->nullable();                            // ["fri","sat"]; null = todos
            $t->string('from_time', 5)->nullable();
            $t->string('to_time', 5)->nullable();
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        // ------------------------------------------------------------------ entregadores
        Schema::create('dl_couriers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->string('name', 80);                                  // como aparece para loja e cliente
            $t->text('phone');                                       // criptografados
            $t->text('cpf')->nullable();
            $t->string('cpf_hash', 64)->nullable()->index();
            $t->text('pix_key')->nullable();
            $t->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();
            $t->string('vehicle', 10);                               // bike | moto | car | foot
            $t->string('vehicle_model', 60)->nullable();
            $t->string('plate', 8)->nullable();
            $t->boolean('network')->default(false);                  // aceita ofertas da rede da plataforma
            $t->string('status', 12)->default('draft');              // draft | pending | approved | rejected | blocked
            $t->string('review_note', 400)->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->boolean('online')->default(false);
            $t->decimal('lat', 9, 6)->nullable();                    // só o último ponto, só enquanto está online
            $t->decimal('lng', 9, 6)->nullable();
            $t->timestamp('seen_at')->nullable();
            $t->unsignedSmallInteger('rating_avg')->nullable();
            $t->unsignedInteger('rating_count')->default(0);
            $t->unsignedInteger('done_count')->default(0);
            $t->timestamps();
            $t->index(['online', 'status']);
        });
        Schema::create('dl_courier_docs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('courier_id')->constrained('dl_couriers')->cascadeOnDelete();
            $t->string('kind', 10);                                  // identity | selfie | cnh | crlv
            $t->string('path', 200)->nullable();                     // disco privado; apagado depois da decisão
            $t->string('mime', 60)->nullable();
            $t->string('status', 10)->default('pending');            // pending | approved | rejected
            $t->timestamps();
            $t->unique(['courier_id', 'kind']);
        });
        Schema::create('dl_store_couriers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('courier_id')->constrained('dl_couriers')->cascadeOnDelete();
            $t->string('status', 10)->default('invited');            // invited | active
            $t->unsignedInteger('pay_cents')->default(0);            // combinado por entrega entre loja e entregador
            $t->timestamps();
            $t->unique(['store_id', 'courier_id']);
        });

        // ------------------------------------------------------------------ pedidos
        Schema::create('dl_orders', function (Blueprint $t) {
            $t->id();
            $t->string('code', 12)->unique();                        // DF-XXXXXXXX
            $t->string('request_key', 40);                           // toque duplo não vira dois pedidos
            $t->foreignId('store_id')->constrained('dl_stores')->restrictOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 18);                                // Engine\OrderFlow
            $t->string('kind', 8);                                   // delivery | pickup
            $t->string('delivery_mode', 10)->nullable();             // own | network | external
            $t->string('pay_method', 8);                             // online | cash | card | pix
            $t->string('pay_status', 12);                            // awaiting | pending | approved | on_delivery | received | refunding | refunded | chargeback | void
            $t->text('customer_name')->nullable();                   // criptografados
            $t->text('customer_phone')->nullable();
            $t->text('address')->nullable();                         // JSON criptografado
            $t->string('neighborhood', 120)->nullable();             // região de destino, sem a rua
            $t->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();
            $t->unsignedInteger('distance_m')->nullable();
            $t->unsignedInteger('subtotal_cents');
            $t->unsignedInteger('delivery_cents')->default(0);       // antes dos descontos
            $t->unsignedInteger('discount_store_cents')->default(0);
            $t->unsignedInteger('discount_platform_cents')->default(0);
            $t->unsignedInteger('total_cents');
            $t->unsignedInteger('change_for_cents')->nullable();
            $t->json('discounts')->nullable();                       // fotografia: o que foi aplicado e quem paga
            $t->json('terms')->nullable();                           // fotografia: loja, prazos, comissão e regras do dia
            $t->unsignedInteger('commission_cents')->default(0);
            $t->foreignId('coupon_id')->nullable()->constrained('dl_coupons')->nullOnDelete();
            $t->unsignedInteger('points_used')->default(0);
            $t->string('note', 400)->nullable();
            $t->text('confirm_code');                                // código de entrega, criptografado
            $t->unsignedTinyInteger('code_attempts')->default(0);
            $t->unsignedSmallInteger('prep_minutes')->nullable();    // prazo informado ao aceitar
            $t->timestamp('expected_at')->nullable();
            $t->string('closed_by', 10)->nullable();                 // customer | store | staff | system
            $t->string('close_reason', 300)->nullable();
            $t->timestamp('expires_at')->nullable();                 // prazo para pagar ou para a loja aceitar
            $t->timestamp('received_at')->nullable();
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('ready_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->boolean('stock_taken')->default(false);
            $t->timestamps();
            $t->unique(['user_id', 'request_key']);
            $t->index(['store_id', 'status']);
            $t->index(['store_id', 'created_at']);
            $t->index(['status', 'expires_at']);
        });
        Schema::create('dl_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('dl_orders')->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained('dl_products')->nullOnDelete();
            $t->string('name', 120);
            $t->string('sku', 40)->nullable();
            $t->unsignedSmallInteger('qty');
            $t->unsignedInteger('list_cents');                       // preço cheio do produto no dia
            $t->unsignedInteger('unit_cents');                       // com promoção do produto e adicionais
            $t->unsignedInteger('total_cents');
            $t->json('options')->nullable();                         // [{group, name, qty, price_cents}]
            $t->string('note', 200)->nullable();
        });
        Schema::create('dl_order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('dl_orders')->cascadeOnDelete();
            $t->string('from_status', 18)->nullable();
            $t->string('to_status', 18);
            $t->string('actor', 10);                                 // customer | store | courier | staff | payment | system
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('note', 300)->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('dl_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('dl_orders')->restrictOnDelete();
            $t->foreignId('store_id')->constrained('dl_stores')->restrictOnDelete();
            $t->string('mp_user_id', 40);                            // conta da loja que recebeu esta cobrança
            $t->unsignedInteger('amount_cents');
            $t->unsignedInteger('fee_cents')->default(0);            // comissão enviada no split; zero quando fica no acerto
            $t->string('status', 14)->default('created');            // created | pending | approved | rejected | cancelled | refunding | refunded | chargeback
            $t->string('idempotency_key', 40)->unique();
            $t->string('preference_id', 80)->nullable();
            $t->string('checkout_url', 500)->nullable();
            $t->string('mp_payment_id', 40)->nullable()->index();
            $t->string('mp_method', 40)->nullable();                 // pix, master… informado pelo Mercado Pago
            $t->string('refund_reason', 200)->nullable();
            $t->string('last_error', 200)->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'checked_at']);
        });
        Schema::create('dl_payment_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->nullable()->constrained('dl_payments')->nullOnDelete();
            $t->string('source', 10);                                // webhook | reconcile | refund
            $t->string('request_id', 100)->nullable()->unique();
            $t->string('topic', 40)->nullable();
            $t->string('data_id', 60)->nullable();
            $t->string('mp_status', 30)->nullable();
            $t->string('result', 30);
            $t->timestamp('created_at');
            $t->index('created_at');
        });
        Schema::create('dl_coupon_uses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('coupon_id')->constrained('dl_coupons')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('order_id')->unique()->constrained('dl_orders')->cascadeOnDelete();
            $t->unsignedInteger('discount_cents');
            $t->timestamp('created_at');
            $t->index(['coupon_id', 'user_id']);
        });

        Schema::create('dl_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->unique()->constrained('dl_orders')->cascadeOnDelete();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('courier_id')->nullable()->constrained('dl_couriers')->nullOnDelete();
            $t->string('mode', 10);                                  // own | network | external
            $t->string('status', 10)->default('waiting');            // waiting | searching | assigned | picked | done | cancelled
            $t->unsignedInteger('pay_cents')->nullable();            // ganho do entregador, combinado antes de ele aceitar
            $t->string('operator', 60)->nullable();                  // serviço externo chamado pela loja
            $t->string('tracking_url', 400)->nullable();
            $t->timestamp('search_started_at')->nullable();
            $t->timestamp('assigned_at')->nullable();
            $t->timestamp('picked_at')->nullable();
            $t->timestamp('done_at')->nullable();
            $t->timestamp('paid_at')->nullable();                    // a loja disse que pagou
            $t->timestamp('pay_confirmed_at')->nullable();           // o entregador confirmou
            $t->timestamps();
            $t->index(['courier_id', 'status']);
            $t->index(['status', 'mode']);
        });
        Schema::create('dl_delivery_offers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('delivery_id')->constrained('dl_deliveries')->cascadeOnDelete();
            $t->foreignId('courier_id')->constrained('dl_couriers')->cascadeOnDelete();
            $t->string('status', 10)->default('open');               // open | accepted | refused | expired | lost
            $t->unsignedInteger('pickup_m')->nullable();
            $t->timestamp('expires_at');
            $t->timestamps();
            $t->unique(['delivery_id', 'courier_id']);
            $t->index(['courier_id', 'status']);
        });

        // ------------------------------------------------------------------ modelo comercial (tudo vazio: nada é cobrado sem regra)
        Schema::create('dl_commission_rules', function (Blueprint $t) {
            $t->id();
            $t->string('scope', 10);                                 // global | category | plan | store
            $t->unsignedBigInteger('scope_id')->nullable();
            $t->string('name', 100);
            $t->unsignedSmallInteger('percent_bp')->default(0);
            $t->unsignedInteger('fixed_cents')->default(0);
            $t->boolean('promo')->default(false);                    // condição especial: vale por cima da regra comum do mesmo nível
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['scope', 'scope_id']);
        });
        Schema::create('dl_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('plan_id')->constrained('dl_plans')->restrictOnDelete();
            $t->unsignedInteger('monthly_cents');                    // preço do dia da contratação
            $t->date('starts_on');
            $t->date('ends_on');
            $t->string('note', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        // Acerto entre loja e plataforma. Positivo: a loja deve. Negativo: a plataforma deve. Nunca se edita o valor.
        Schema::create('dl_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->restrictOnDelete();
            $t->foreignId('order_id')->nullable()->constrained('dl_orders')->nullOnDelete();
            $t->string('kind', 14);                                  // commission | coupon_credit | reversal | plan | service
            $t->integer('amount_cents');
            $t->string('status', 10)->default('open');               // open | settled | split
            $t->string('note', 200)->nullable();
            $t->timestamp('settled_at')->nullable();
            $t->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['order_id', 'kind']);
            $t->index(['store_id', 'status']);
        });

        // ------------------------------------------------------------------ reputação, favoritos, fidelidade e atendimento
        Schema::create('dl_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->unique()->constrained('dl_orders')->cascadeOnDelete();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('courier_id')->nullable()->constrained('dl_couriers')->nullOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->json('scores');                                      // loja: 5 critérios de 1 a 5
            $t->unsignedSmallInteger('score');                       // centésimos
            $t->string('comment', 1000)->nullable();
            $t->json('courier_scores')->nullable();
            $t->unsignedSmallInteger('courier_score')->nullable();
            $t->string('reply', 1000)->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->string('status', 10)->default('visible');            // visible | hidden
            $t->timestamps();
            $t->index(['store_id', 'status']);
        });
        Schema::create('dl_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('target', 10);                                // store | product | review
            $t->unsignedBigInteger('target_id');
            $t->string('reason', 12);
            $t->string('note', 400)->nullable();
            $t->string('snapshot', 1000)->nullable();
            $t->string('status', 10)->default('open');               // open | accepted | dismissed
            $t->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->unique(['target', 'target_id', 'user_id']);
        });
        Schema::create('dl_favorites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained('dl_products')->cascadeOnDelete();
            $t->timestamps();
            $t->index(['user_id', 'store_id']);
        });
        Schema::create('dl_loyalty', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->constrained('dl_orders')->nullOnDelete();
            $t->string('kind', 8);                                   // earn | use | back
            $t->integer('points');
            $t->timestamp('created_at');
            $t->unique(['order_id', 'kind']);
            $t->index(['store_id', 'user_id']);
        });
        Schema::create('dl_tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('dl_orders')->cascadeOnDelete();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('subject', 12);                               // DlCatalog::SUBJECTS
            $t->string('status', 10)->default('open');               // open | answered | closed
            $t->timestamps();
            $t->index(['store_id', 'status']);
        });
        Schema::create('dl_ticket_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained('dl_tickets')->cascadeOnDelete();
            $t->string('author', 10);                                // customer | store | staff
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('body');                                        // criptografado
            $t->timestamp('created_at');
        });
        Schema::create('dl_notices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->foreignId('order_id')->nullable()->constrained('dl_orders')->cascadeOnDelete();
            $t->string('area', 8)->default('customer');              // customer | store | courier
            $t->string('event', 20);
            $t->string('channel', 10);                               // internal | email | push | whatsapp
            $t->string('title', 120);
            $t->string('body', 400);
            $t->string('link', 200)->nullable();
            $t->string('status', 12);                                // delivered | queued | sent | tried | failed | unavailable
            $t->string('error', 160)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamp('created_at');
            $t->index(['user_id', 'channel', 'read_at']);
        });
        Schema::create('dl_push', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('endpoint', 500);
            $t->string('endpoint_hash', 64)->unique();
            $t->string('public_key', 200);
            $t->string('auth_token', 100);
            $t->timestamps();
        });
        // Só somas do dia: visitas à loja e montagem de carrinho, para a taxa de conversão
        Schema::create('dl_metrics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('store_id')->constrained('dl_stores')->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('carts')->default(0);
            $t->unsignedInteger('whatsapp')->default(0);
            $t->unique(['store_id', 'day']);
        });
        Schema::create('dl_banners', function (Blueprint $t) {
            $t->id();
            $t->foreignId('municipality_id')->nullable()->constrained('municipalities')->nullOnDelete();   // null = todas as cidades
            $t->foreignId('store_id')->nullable()->constrained('dl_stores')->cascadeOnDelete();
            $t->string('title', 80);
            $t->string('text', 140)->nullable();
            $t->string('image_path', 200)->nullable();
            $t->string('link', 200)->nullable();                     // caminho dentro do site
            $t->boolean('sponsored')->default(false);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        if (Schema::hasTable('advertising_placements') && ! DB::table('advertising_placements')->where('key', 'delivery_banner')->exists()) {
            DB::table('advertising_placements')->insert(['key' => 'delivery_banner', 'name' => 'Delivery Food: banner patrocinado (início e busca)', 'created_at' => now(), 'updated_at' => now()]);
        }
        ForeignKeyIndexer::run(self::TABLES);
        DlRegion::install();
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasTable('advertising_placements')) {
            DB::table('advertising_placements')->where('key', 'delivery_banner')->delete();
        }
    }
};
