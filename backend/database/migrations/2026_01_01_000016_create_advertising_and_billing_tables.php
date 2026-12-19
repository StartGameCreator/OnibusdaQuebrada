<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fase 4 — publicidade regional, planos, campanhas, cobrança e métricas. Nenhum valor fixo no código. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advertisers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('business_name', 160);
            $table->string('document', 14); // CPF (11) ou CNPJ (14), só dígitos
            $table->string('category', 30); // supermercado, farmacia, restaurante, ...
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 15)->default('pending'); // pending, approved, rejected, suspended
            $table->string('payment_customer_ref', 100)->nullable(); // id do cliente no provedor de pagamento
            $table->timestamps();
            $table->unique('user_id');
        });

        // Locais de exibição configuráveis pelo painel (inclui AdSense por espaço)
        Schema::create('advertising_placements', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique(); // home_banner, schedule_banner, sponsored_card, line_context, offers, radio
            $table->string('name', 120);
            $table->boolean('is_enabled')->default(true);
            $table->boolean('programmatic_enabled')->default(false); // AdSense quando não houver campanha própria
            $table->string('adsense_slot_id', 40)->nullable();
            $table->unsignedTinyInteger('frequency_cap_per_hour')->default(6);
            $table->timestamps();
        });

        Schema::create('advertising_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60); // Bronze, Prata, Ouro, Premium, Patrocínio regional, Patrocínio de rádio
            $table->string('tier', 20); // bronze, silver, gold, premium, regional_sponsor, radio_sponsor
            $table->unsignedInteger('price_cents');
            $table->unsignedSmallInteger('duration_days');
            $table->unsignedTinyInteger('max_regions')->default(1);
            $table->unsignedTinyInteger('priority')->default(1); // peso na rotação de anúncios
            $table->json('placements'); // chaves de advertising_placements permitidas
            $table->string('description', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('advertising_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advertiser_id')->constrained()->cascadeOnDelete();
            $table->foreignId('advertising_plan_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            // draft, pending_payment, pending_review, scheduled, active, paused, ended, rejected
            $table->string('status', 20)->default('draft');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->json('municipality_ids')->nullable(); // null = todos
            $table->json('line_ids')->nullable();          // anúncios contextuais por linha
            $table->json('placements');
            $table->foreignId('renewed_from_id')->nullable()->constrained('advertising_campaigns')->nullOnDelete();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'starts_on', 'ends_on']);
        });

        Schema::create('advertising_creatives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advertising_campaign_id')->constrained()->cascadeOnDelete();
            $table->string('format', 20); // banner, card, offer, coupon, radio_spot
            $table->string('title', 80);
            $table->string('body', 280)->nullable();
            $table->string('image_path', 500)->nullable();
            $table->string('link_url', 500)->nullable();
            $table->string('coupon_code', 30)->nullable();
            $table->string('review_status', 15)->default('pending'); // pending, approved, rejected
            $table->timestamps();
        });

        // Métricas agregadas por dia (sem dados pessoais): nomes conforme o briefing
        foreach (['advertising_impressions', 'advertising_clicks'] as $name) {
            Schema::create($name, function (Blueprint $table) use ($name) {
                $table->id();
                $table->foreignId('advertising_creative_id')->constrained()->cascadeOnDelete();
                $table->foreignId('advertising_campaign_id')->constrained()->cascadeOnDelete();
                $table->string('placement', 40);
                $table->date('day');
                $table->unsignedInteger('total')->default(0);
                $table->unique(['advertising_creative_id', 'placement', 'day'], $name.'_unique');
                $table->index(['advertising_campaign_id', 'day']);
            });
        }

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advertiser_id')->constrained()->cascadeOnDelete();
            $table->foreignId('advertising_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('advertising_plan_id')->constrained()->restrictOnDelete();
            $table->string('status', 15)->default('pending'); // pending, active, expired, canceled
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advertiser_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('advertising_campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description', 200);
            $table->unsignedInteger('amount_cents');
            $table->date('due_on');
            $table->string('status', 15)->default('open'); // open, paid, canceled, overdue, refunded
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20); // sandbox, asaas, ...
            $table->string('provider_ref', 100)->nullable()->unique();
            $table->string('method', 15); // pix, boleto, card
            $table->string('status', 15)->default('pending'); // pending, confirmed, failed, refunded, canceled
            $table->unsignedInteger('amount_cents');
            $table->text('pix_copy_paste')->nullable();
            $table->longText('pix_qr_base64')->nullable();
            $table->string('boleto_url', 500)->nullable();
            $table->string('boleto_barcode', 120)->nullable();
            $table->string('checkout_url', 500)->nullable(); // cartão: página segura do provedor (não tocamos em dados de cartão)
            $table->json('raw')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        // Integração com o Marketplace Lojas da Quebrada (config + destaques manuais enquanto não há API)
        Schema::create('marketplace_integrations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->default('Lojas da Quebrada');
            $table->string('site_url', 500);
            $table->string('api_base_url', 500)->nullable();
            $table->text('api_key')->nullable(); // criptografado (cast encrypted)
            $table->boolean('api_enabled')->default(false);
            $table->json('featured')->nullable(); // [{title, subtitle, image_url, link_url, kind: product|store|offer|coupon, coupon_code}]
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('marketplace_clicks', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('target', 40); // site, featured, store, offer
            $table->unsignedInteger('total')->default(0);
            $table->unique(['day', 'target']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketplace_clicks');
        Schema::dropIfExists('marketplace_integrations');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('advertising_clicks');
        Schema::dropIfExists('advertising_impressions');
        Schema::dropIfExists('advertising_creatives');
        Schema::dropIfExists('advertising_campaigns');
        Schema::dropIfExists('advertising_plans');
        Schema::dropIfExists('advertising_placements');
        Schema::dropIfExists('advertisers');
    }
};
