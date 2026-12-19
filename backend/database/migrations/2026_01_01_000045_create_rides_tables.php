<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Motorista da Quebrada (ADR-059): mobilidade no estilo Uber, mais simples.
 * - Cada motorista tem a própria tabela de preço por categoria (o passageiro escolhe o motorista vendo preço,
 *   distância e nota).
 * - Pagamento direto ao motorista (dinheiro, Pix ou maquininha dele). Estrutura para o motorista ligar a conta
 *   Mercado Pago dele (OAuth); o checkout fica desligado nesta fase.
 * - Promoções ligadas a lojistas da quebrada (cupom liberado ao concluir a corrida, ou desconto bancado
 *   pelo motorista que aderir).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ride_drivers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('display_name', 80);
            $t->text('phone');                                // criptografado, nunca aparece para o passageiro
            $t->foreignId('municipality_id')->constrained();  // cidade base (IBGE)
            $t->string('status', 12)->default('draft');       // draft | pending | approved | rejected | suspended
            $t->string('review_note', 300)->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            // Formas de pagamento aceitas (sem checkout nesta fase)
            $t->boolean('accepts_cash')->default(true);
            $t->boolean('accepts_pix')->default(false);
            $t->boolean('accepts_card')->default(false);
            $t->text('pix_key')->nullable();                  // criptografada; aparece ao passageiro só no fim da corrida
            $t->string('pix_key_type', 10)->nullable();       // cpf | cnpj | email | phone | random
            $t->string('pix_name', 80)->nullable();
            // Mercado Pago do motorista (OAuth; checkout desligado nesta fase)
            $t->string('mp_status', 12)->default('none');     // none | connected | revoked
            $t->string('mp_user_id', 40)->nullable();
            $t->text('mp_access_token')->nullable();          // criptografado
            $t->text('mp_refresh_token')->nullable();         // criptografado
            $t->string('mp_public_key', 120)->nullable();
            $t->timestamp('mp_expires_at')->nullable();
            $t->timestamp('mp_connected_at')->nullable();
            // Disponível (radar)
            $t->boolean('is_online')->default(false);
            $t->timestamp('online_since')->nullable();
            $t->decimal('live_lat', 9, 6)->nullable();
            $t->decimal('live_lng', 9, 6)->nullable();
            $t->unsignedSmallInteger('live_heading')->nullable();
            $t->unsignedSmallInteger('live_accuracy_m')->nullable();
            $t->timestamp('live_at')->nullable();
            $t->foreignId('online_vehicle_id')->nullable();
            $t->unsignedBigInteger('current_ride_id')->nullable();
            // Reputação
            $t->decimal('rating_avg', 3, 2)->default(0);
            $t->unsignedInteger('rating_count')->default(0);
            $t->unsignedInteger('rides_done')->default(0);
            $t->unsignedInteger('rides_cancelled')->default(0);
            $t->timestamps();
            $t->index(['status', 'is_online', 'live_at']);
            $t->index(['live_lat', 'live_lng']);
        });

        Schema::create('ride_vehicles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ride_driver_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 8);                            // car | moto | van | truck | utility
            $t->string('plate', 8);
            $t->string('make', 40);
            $t->string('model', 60);
            $t->string('color', 30);
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('seats')->default(4);
            $t->string('cargo_note', 120)->nullable();         // fretes: "baú 3 m³", "carroceria aberta"
            $t->json('categories');                           // car, moto, delivery, xl, freight
            $t->string('status', 12)->default('pending');     // pending | approved | rejected
            $t->string('review_note', 300)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->index(['ride_driver_id', 'status']);
        });

        // Documentos (CNH com EAR, CRLV, antecedentes, selfie): disco privado, vistos só pela equipe (auditado)
        Schema::create('ride_driver_docs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ride_driver_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ride_vehicle_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('kind', 10);                           // cnh | crlv | criminal | selfie
            $t->string('path');
            $t->string('mime', 60);
            $t->date('valid_until')->nullable();
            $t->string('status', 12)->default('pending');     // pending | approved | rejected
            $t->string('review_note', 300)->nullable();
            $t->timestamps();
            $t->index(['ride_driver_id', 'kind']);
        });

        // Tabela de preço de cada motorista, por categoria (centavos)
        Schema::create('ride_tariffs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ride_driver_id')->constrained()->cascadeOnDelete();
            $t->string('category', 10);
            $t->unsignedInteger('base_cents');                // bandeirada
            $t->unsignedInteger('per_km_cents');
            $t->unsignedInteger('per_min_cents')->default(0);
            $t->unsignedInteger('min_cents');                 // corrida mínima
            $t->unsignedInteger('helper_cents')->nullable();  // fretes: ajudante
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['ride_driver_id', 'category']);
        });

        Schema::create('ride_promos', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 12);                           // store_coupon | ride_discount
            $t->string('title', 120);
            $t->string('description', 600)->nullable();
            $t->string('merchant_name', 120);
            $t->string('merchant_url', 300)->nullable();      // página da loja (Lojas da Quebrada ou outra https)
            $t->string('merchant_address', 200)->nullable();
            $t->decimal('merchant_lat', 9, 6)->nullable();
            $t->decimal('merchant_lng', 9, 6)->nullable();
            $t->unsignedSmallInteger('radius_m')->nullable(); // cupom só para corrida que termina perto da loja
            $t->string('coupon_code', 30)->nullable();        // código a mostrar na loja
            $t->string('benefit', 160)->nullable();           // "10% em qualquer compra", "pastel grátis"
            $t->unsignedTinyInteger('discount_percent')->nullable();
            $t->unsignedInteger('discount_cents')->nullable();
            $t->unsignedInteger('max_discount_cents')->nullable();
            $t->json('categories')->nullable();
            $t->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $t->char('uf', 2)->nullable();
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->unsignedInteger('max_uses')->nullable();
            $t->unsignedInteger('uses')->default(0);
            $t->unsignedTinyInteger('per_user_limit')->default(1);
            $t->boolean('active')->default(true);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['active', 'ends_at']);
        });

        // Motoristas que aderem a uma promoção de desconto (eles bancam o desconto)
        Schema::create('ride_promo_drivers', function (Blueprint $t) {
            $t->foreignId('ride_promo_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ride_driver_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->primary(['ride_promo_id', 'ride_driver_id']);
        });

        Schema::create('rides', function (Blueprint $t) {
            $t->id();
            $t->string('code', 12)->unique();                 // código curto para suporte
            $t->string('share_token', 40)->unique();          // acompanhar a viagem (família)
            $t->foreignId('passenger_id')->constrained('users');
            $t->foreignId('ride_driver_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('ride_vehicle_id')->nullable()->constrained()->nullOnDelete();
            $t->string('category', 10);
            $t->string('status', 12);                         // requested | accepted | arrived | in_progress | completed | cancelled | expired | declined
            $t->decimal('origin_lat', 9, 6);
            $t->decimal('origin_lng', 9, 6);
            $t->string('origin_address', 200);
            $t->decimal('dest_lat', 9, 6);
            $t->decimal('dest_lng', 9, 6);
            $t->string('dest_address', 200);
            $t->unsignedInteger('distance_m');
            $t->unsignedInteger('duration_s');
            $t->text('polyline')->nullable();
            $t->string('route_source', 10)->default('estimate'); // google | estimate
            $t->unsignedInteger('price_cents');               // pela tabela do motorista escolhido
            $t->unsignedInteger('discount_cents')->default(0);
            $t->unsignedInteger('final_cents')->nullable();
            $t->foreignId('ride_promo_id')->nullable()->constrained()->nullOnDelete();
            $t->string('payment_method', 6);                  // cash | pix | card
            $t->string('notes', 300)->nullable();
            $t->text('delivery')->nullable();                 // entrega/frete criptografado (cast encrypted:array): texto, não json
            $t->unsignedTinyInteger('helpers')->default(0);
            $t->string('start_pin', 4);                       // passageiro informa ao motorista para começar
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('arrived_at')->nullable();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->string('cancelled_by', 10)->nullable();       // passenger | driver | system
            $t->string('cancel_reason', 200)->nullable();
            $t->timestamps();
            $t->index(['passenger_id', 'status']);
            $t->index(['ride_driver_id', 'status']);
            $t->index(['status', 'expires_at']);
        });

        Schema::create('ride_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('body', 500);
            $t->timestamp('created_at')->nullable();
            $t->index(['ride_id', 'id']);
        });

        Schema::create('ride_ratings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ride_id')->constrained()->cascadeOnDelete();
            $t->string('by', 10);                             // passenger | driver
            $t->unsignedTinyInteger('stars');
            $t->json('tags')->nullable();
            $t->string('comment', 400)->nullable();
            $t->timestamps();
            $t->unique(['ride_id', 'by']);
        });

        // Cupom de lojista liberado ao passageiro depois da corrida
        Schema::create('ride_coupons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ride_promo_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('ride_id')->nullable()->constrained()->nullOnDelete();
            $t->string('code', 30);
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'ride_promo_id']);
        });
    }

    public function down(): void
    {
        foreach (['ride_coupons', 'ride_ratings', 'ride_messages', 'rides', 'ride_promo_drivers', 'ride_promos', 'ride_tariffs', 'ride_driver_docs', 'ride_vehicles', 'ride_drivers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
