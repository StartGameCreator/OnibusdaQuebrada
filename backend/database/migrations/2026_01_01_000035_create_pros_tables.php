<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Profissionais da Quebrada (profissionais.daquebrada.app.br) — ADR-045.
 * Marketplace de serviços: pedido de orçamento (até N propostas), contato direto, serviços com preço
 * fixo e agenda. A plataforma NÃO intermedia pagamento. Planos, créditos e destaque pago existem,
 * com preços só no banco, e ficam desligados até a equipe ligar a cobrança (pro_settings).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pro_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('pro_categories')->nullOnDelete();
            $t->string('slug', 60)->unique();
            $t->string('name', 80);
            $t->string('icon', 40)->nullable();                         // nome do ícone (lucide)
            $t->string('council', 12)->nullable();                      // conselho de classe exigido (CREA, OAB…)
            $t->unsignedSmallInteger('quote_credits')->default(1);       // créditos para responder um pedido (quando cobrança ligada)
            $t->json('questions')->nullable();                           // perguntas do formulário de pedido
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('pro_plans', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 40)->unique();
            $t->string('name', 60);
            $t->unsignedInteger('price_cents')->default(0);               // só do banco, definido no painel
            $t->unsignedSmallInteger('period_days')->default(30);
            $t->unsignedSmallInteger('monthly_quotes')->nullable();       // propostas incluídas por período (null = sem limite)
            $t->unsignedSmallInteger('credits_included')->default(0);
            $t->unsignedSmallInteger('max_services')->default(5);
            $t->unsignedSmallInteger('max_portfolio')->default(12);
            $t->boolean('search_boost')->default(false);
            $t->string('badge', 30)->nullable();
            $t->string('description', 300)->nullable();
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('pro_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('slug', 80)->unique();
            $t->string('kind', 10)->default('person');                    // person | company
            $t->string('name', 100);
            $t->string('headline', 140)->nullable();
            $t->text('bio')->nullable();
            $t->foreignId('main_category_id')->nullable()->constrained('pro_categories')->nullOnDelete();
            $t->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedSmallInteger('service_radius_km')->default(15);
            $t->boolean('serves_remote')->default(false);
            $t->unsignedTinyInteger('years_experience')->nullable();
            $t->text('whatsapp')->nullable();                              // criptografado
            $t->boolean('show_whatsapp')->default(false);                  // só para quem está logado
            $t->string('document_type', 4)->nullable();                   // cpf | cnpj
            $t->char('document_hash', 64)->nullable()->index();            // HMAC: um documento, um perfil
            $t->string('document_last', 4)->nullable();
            $t->string('document_status', 10)->default('none');           // none | pending | verified | rejected
            $t->string('document_note', 200)->nullable();
            $t->timestamp('document_verified_at')->nullable();
            $t->foreignId('document_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('avatar_media_id')->nullable();
            $t->foreignId('cover_media_id')->nullable();
            $t->string('status', 10)->default('active');                   // active | paused | suspended
            $t->string('suspended_reason', 200)->nullable();
            $t->decimal('rating_avg', 3, 2)->default(0);
            $t->unsignedInteger('rating_count')->default(0);
            $t->unsignedInteger('jobs_done')->default(0);
            $t->unsignedInteger('response_minutes')->nullable();          // mediana do tempo de resposta
            $t->unsignedTinyInteger('response_rate')->nullable();         // % de pedidos respondidos que viu
            $t->foreignId('plan_id')->nullable()->constrained('pro_plans')->nullOnDelete();
            $t->timestamp('plan_expires_at')->nullable();
            $t->integer('credits')->default(0);
            $t->unsignedInteger('views')->default(0);
            $t->timestamp('last_active_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'municipality_id']);
        });

        Schema::create('pro_profile_category', function (Blueprint $t) {
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pro_category_id')->constrained()->cascadeOnDelete();
            $t->primary(['pro_profile_id', 'pro_category_id']);
        });

        Schema::create('pro_media', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type', 12);                                  // profile | request | review
            $t->unsignedBigInteger('owner_id');
            $t->string('role', 12);                                        // avatar | cover | portfolio | photo
            $t->uuid('uuid')->unique();
            $t->unsignedSmallInteger('position')->default(0);
            $t->string('status', 12)->default('processing');
            $t->string('tmp_path')->nullable();
            $t->json('widths')->nullable();
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->unsignedInteger('original_bytes')->nullable();
            $t->unsignedInteger('webp_bytes')->nullable();
            $t->text('placeholder')->nullable();
            $t->string('alt', 160)->nullable();
            $t->foreignId('pro_category_id')->nullable()->constrained()->nullOnDelete();   // portfólio: de qual serviço
            $t->string('error', 255)->nullable();
            $t->timestamps();
            $t->index(['owner_type', 'owner_id', 'role']);
        });

        // Registro em conselho de classe (CREA, OAB, CRM…): conferido pela equipe
        Schema::create('pro_licenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->string('council', 12);
            $t->string('number', 30);
            $t->char('uf', 2);
            $t->string('status', 10)->default('pending');                 // pending | verified | rejected
            $t->string('note', 200)->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['council', 'uf', 'number']);
        });

        // Foto de documento para o selo: guardada em disco PRIVADO e apagada depois da conferência
        Schema::create('pro_verification_files', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->string('purpose', 10);                                     // document | license
            $t->unsignedBigInteger('license_id')->nullable();
            $t->string('path');
            $t->string('mime', 40);
            $t->timestamps();
        });

        // Serviços com preço fixo (pacotes)
        Schema::create('pro_services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pro_category_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title', 100);
            $t->string('description', 600)->nullable();
            $t->unsignedInteger('price_cents');
            $t->string('price_type', 8)->default('fixed');                // fixed | from
            $t->string('unit', 10)->default('servico');                   // servico | hora | diaria | m2 | visita | mes
            $t->unsignedSmallInteger('duration_minutes')->nullable();
            $t->boolean('bookable')->default(false);                      // pede dia e hora na agenda
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('pro_availability', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('weekday');                            // 0 = domingo
            $t->time('start_time');
            $t->time('end_time');
            $t->index(['pro_profile_id', 'weekday']);
        });

        Schema::create('pro_time_off', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('note', 100)->nullable();
            $t->timestamps();
        });

        // Pedido de orçamento
        Schema::create('pro_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pro_category_id')->constrained();
            $t->foreignId('target_profile_id')->nullable()->constrained('pro_profiles')->nullOnDelete();   // pedido direto a um profissional
            $t->string('title', 120);
            $t->text('description');
            $t->json('answers')->nullable();
            $t->foreignId('municipality_id')->constrained();
            $t->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $t->string('neighborhood', 80)->nullable();
            $t->string('urgency', 10)->default('flexible');                // today | week | month | flexible
            $t->unsignedInteger('budget_cents')->nullable();
            $t->boolean('remote_ok')->default(false);
            $t->string('status', 10)->default('open');                     // open | closed | hired | expired | cancelled | removed
            $t->unsignedTinyInteger('max_quotes')->default(5);
            $t->unsignedTinyInteger('quotes_count')->default(0);
            $t->unsignedInteger('notified_count')->default(0);
            $t->foreignId('hired_quote_id')->nullable();
            $t->timestamp('expires_at')->index();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'pro_category_id', 'municipality_id']);
        });

        Schema::create('pro_quotes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_request_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->text('message');
            $t->unsignedInteger('price_cents')->nullable();
            $t->string('price_type', 8)->default('fixed');                // fixed | from | visit | hour
            $t->date('available_from')->nullable();
            $t->unsignedSmallInteger('duration_days')->nullable();
            $t->string('status', 10)->default('sent');                     // sent | viewed | accepted | declined | withdrawn
            $t->string('charged', 8)->default('free');                     // free | plan | credits
            $t->unsignedSmallInteger('credits_spent')->default(0);
            $t->timestamp('viewed_at')->nullable();
            $t->unsignedInteger('response_minutes')->nullable();
            $t->timestamps();
            $t->unique(['pro_request_id', 'pro_profile_id']);
        });

        // Contratação (de proposta, serviço com preço fixo, horário na agenda ou contato direto)
        Schema::create('pro_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $t->string('source', 8);                                       // quote | service | booking | direct
            $t->foreignId('pro_request_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pro_quote_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pro_service_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title', 120);
            $t->text('details')->nullable();
            $t->unsignedInteger('price_cents')->nullable();                // combinado (cópia); pagamento é direto entre as partes
            $t->dateTime('starts_at')->nullable();
            $t->dateTime('ends_at')->nullable();
            $t->text('address')->nullable();                               // criptografado; o profissional vê só depois de aceitar
            $t->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 10)->default('requested');                // requested | accepted | declined | cancelled | done
            $t->timestamp('accepted_at')->nullable();
            $t->timestamp('pro_done_at')->nullable();
            $t->timestamp('client_done_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('cancel_reason', 200)->nullable();
            $t->timestamps();
            $t->index(['pro_profile_id', 'status', 'starts_at']);
            $t->index(['client_id', 'status']);
        });

        Schema::create('pro_reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_order_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedTinyInteger('rating');
            $t->json('criteria')->nullable();                              // pontualidade, qualidade, preço justo, comunicação, limpeza
            $t->text('comment')->nullable();
            $t->text('reply')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->boolean('would_hire_again')->default(true);
            $t->string('status', 8)->default('visible');                   // visible | hidden
            $t->string('hidden_reason', 200)->nullable();
            $t->timestamps();
            $t->index(['pro_profile_id', 'status']);
        });

        // Conversa do marketplace (sempre ligada a um pedido, proposta, contratação ou contato pelo perfil)
        Schema::create('pro_threads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('client_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('pro_request_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('pro_order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('subject', 120);
            $t->timestamp('last_message_at')->nullable();
            $t->timestamp('client_read_at')->nullable();
            $t->timestamp('pro_read_at')->nullable();
            $t->timestamps();
            $t->unique(['pro_profile_id', 'client_id', 'pro_request_id']);
        });

        Schema::create('pro_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_thread_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $t->text('body');
            $t->string('kind', 8)->default('text');                        // text | system
            $t->timestamps();
            $t->index(['pro_thread_id', 'id']);
        });

        Schema::create('pro_favorites', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->primary(['user_id', 'pro_profile_id']);
        });

        Schema::create('pro_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
            $t->string('target_type', 10);                                 // profile | request | quote | review | message
            $t->unsignedBigInteger('target_id');
            $t->string('reason', 20);
            $t->string('details', 500)->nullable();
            $t->json('snapshot')->nullable();
            $t->string('status', 10)->default('open');
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('resolution', 200)->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        // Cobrança (desligada por padrão): pacotes de créditos, extrato, assinaturas e destaque pago
        Schema::create('pro_credit_packages', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->unsignedInteger('credits');
            $t->unsignedInteger('price_cents');
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('pro_credit_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->integer('delta');
            $t->integer('balance_after');
            $t->string('reason', 12);                                      // plan | purchase | quote | refund | grant | adjust
            $t->string('ref', 60)->nullable();
            $t->string('note', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['pro_profile_id', 'id']);
        });

        Schema::create('pro_subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pro_plan_id')->constrained();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->unsignedInteger('price_cents');
            $t->string('source', 10)->default('manual');                   // manual (pago fora, ativado pela equipe) | gateway (futuro)
            $t->string('status', 10)->default('active');                   // active | ended | cancelled
            $t->string('note', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('pro_sponsorships', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pro_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('pro_category_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->unsignedInteger('price_cents')->default(0);
            $t->unsignedInteger('impressions')->default(0);
            $t->unsignedInteger('clicks')->default(0);
            $t->string('status', 10)->default('active');
            $t->string('note', 200)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'ends_at']);
        });

        Schema::create('pro_settings', function (Blueprint $t) {
            $t->string('key', 40)->primary();
            $t->json('value')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['pro_settings', 'pro_sponsorships', 'pro_subscriptions', 'pro_credit_entries', 'pro_credit_packages', 'pro_reports', 'pro_favorites', 'pro_messages', 'pro_threads',
            'pro_reviews', 'pro_orders', 'pro_quotes', 'pro_requests', 'pro_time_off', 'pro_availability', 'pro_services', 'pro_verification_files', 'pro_licenses',
            'pro_media', 'pro_profile_category', 'pro_profiles', 'pro_plans', 'pro_categories'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
