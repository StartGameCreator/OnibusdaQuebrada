<?php

use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Marceneiros da Quebrada (ADR-063) — fase 1: fundação, multi-tenant e marketplace.
 * Prefixo mc_ (marcenaria). Usuários, papéis da plataforma, auditoria e notificações são os do ecossistema.
 * Tenant = mc_workshops (marcenaria, autônomo, projetista ou montador); tudo do painel tem workshop_id.
 * Valores em centavos; medidas em milímetros.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Regras comerciais da plataforma (comissão, preços de planos, créditos de IA…): só o superadmin altera.
        Schema::create('mc_settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->json('value');
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('mc_plans', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 40)->unique();
            $t->string('name', 80);
            $t->string('description', 400)->nullable();
            $t->unsignedInteger('price_cents')->default(0);
            $t->string('interval', 10)->default('month');     // month | year
            $t->json('features')->nullable();                 // textos para a página de planos
            $t->json('limits')->nullable();                   // portfolio_items, members, ai_credits_month, featured…
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('mc_specialties', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 40)->unique();
            $t->string('name', 80);
            $t->string('icon', 40)->nullable();
            $t->unsignedSmallInteger('position')->default(0);
        });

        // Tenant: cada marcenaria/profissional tem painel, dados e regras comerciais isolados.
        Schema::create('mc_workshops', function (Blueprint $t) {
            $t->id();
            $t->foreignId('owner_user_id')->constrained('users');
            $t->string('kind', 20);                           // autonomo | empresa | projetista | montador
            $t->string('slug', 80)->unique();
            $t->string('trade_name', 120);                    // nome comercial (vitrine)
            $t->string('legal_name', 160)->nullable();
            $t->string('document_type', 4)->nullable();       // cpf | cnpj
            $t->text('document')->nullable();                 // criptografado
            $t->string('document_masked', 24)->nullable();    // CNPJ completo é público; CPF aparece mascarado
            $t->string('tagline', 160)->nullable();
            $t->text('about')->nullable();
            $t->unsignedBigInteger('logo_media_id')->nullable();
            $t->unsignedBigInteger('cover_media_id')->nullable();
            $t->text('phone')->nullable();                    // criptografado (só para quem contratou)
            $t->text('whatsapp')->nullable();                 // criptografado
            $t->string('public_email', 160)->nullable();
            $t->string('website', 200)->nullable();
            $t->string('instagram', 60)->nullable();
            $t->foreignId('municipality_id')->constrained();
            $t->string('neighborhood', 80)->nullable();
            $t->text('address')->nullable();                  // criptografado; nunca público
            $t->decimal('lat', 9, 6)->nullable();             // aproximado (~1 km) para busca por distância
            $t->decimal('lng', 9, 6)->nullable();
            $t->unsignedSmallInteger('service_radius_km')->default(20);
            $t->json('service_municipalities')->nullable();   // ids IBGE extras atendidos
            $t->unsignedSmallInteger('avg_production_days')->nullable();
            $t->unsignedInteger('price_from_cents')->nullable(); // "projetos a partir de"
            $t->text('warranty_policy')->nullable();
            $t->text('payment_terms')->nullable();
            $t->boolean('accepting_orders')->default(true);
            $t->date('next_available_on')->nullable();
            $t->string('status', 12)->default('draft');       // draft | pending | active | suspended
            $t->string('review_note', 300)->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('featured_until')->nullable();
            $t->string('plan_slug', 40)->default('gratis');
            $t->decimal('rating_avg', 3, 2)->default(0);
            $t->unsignedInteger('rating_count')->default(0);
            $t->unsignedInteger('contracts_count')->default(0);
            $t->unsignedInteger('views')->default(0);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['status', 'municipality_id']);
            $t->index(['status', 'rating_avg']);
            $t->index(['lat', 'lng']);
        });

        Schema::create('mc_workshop_specialty', function (Blueprint $t) {
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('specialty_id')->constrained('mc_specialties')->cascadeOnDelete();
            $t->primary(['workshop_id', 'specialty_id']);
        });

        // Equipe: papéis internos da marcenaria (dono, gerente, projetista, operador de corte, montador, colaborador)
        Schema::create('mc_workshop_members', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $t->string('role', 20);                           // owner | manager | designer | cutting_operator | assembler | collaborator
            $t->json('extra_permissions')->nullable();
            $t->string('status', 10)->default('active');      // invited | active | removed
            $t->string('invited_email', 160)->nullable();
            $t->string('invite_token_hash', 64)->nullable()->unique();
            $t->timestamp('invite_expires_at')->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'user_id']);
        });

        // Perfil individual do profissional (projetista, montador, operador) — pode trabalhar para várias marcenarias
        Schema::create('mc_professional_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $t->json('roles');                                // designer | assembler | cutting_operator | woodworker
            $t->string('headline', 160)->nullable();
            $t->text('bio')->nullable();
            $t->foreignId('municipality_id')->nullable()->constrained();
            $t->boolean('available')->default(true);
            $t->timestamps();
        });

        Schema::create('mc_services', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('description', 600)->nullable();
            $t->unsignedInteger('price_from_cents')->nullable();
            $t->string('unit', 12)->nullable();               // projeto | m2 | m | hora | visita | peca
            $t->boolean('active')->default(true);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        Schema::create('mc_portfolios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->string('title', 120);
            $t->string('category', 30);                       // chave da biblioteca de móveis (cozinha, guarda_roupa…)
            $t->string('environment', 40)->nullable();        // cozinha, quarto, sala…
            $t->text('description')->nullable();
            $t->string('materials', 300)->nullable();
            $t->unsignedSmallInteger('year')->nullable();
            $t->unsignedBigInteger('cover_media_id')->nullable();
            $t->boolean('featured')->default(false);
            $t->unsignedSmallInteger('position')->default(0);
            $t->string('status', 10)->default('published');   // draft | published
            $t->timestamps();
            $t->index(['workshop_id', 'category']);
        });

        Schema::create('mc_portfolio_media', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('portfolio_id')->nullable()->constrained('mc_portfolios')->cascadeOnDelete();
            $t->string('role', 12);                           // logo | cover | portfolio
            $t->string('kind', 6)->default('photo');          // photo | video
            $t->uuid('uuid')->unique();
            $t->string('status', 12)->default('processing');  // processing | ready | failed
            $t->json('widths')->nullable();
            $t->unsignedSmallInteger('width')->nullable();
            $t->unsignedSmallInteger('height')->nullable();
            $t->unsignedInteger('original_bytes')->nullable();
            $t->unsignedInteger('webp_bytes')->nullable();
            $t->text('placeholder')->nullable();
            $t->string('tmp_path')->nullable();
            $t->string('error', 250)->nullable();
            $t->string('alt', 160)->nullable();
            $t->string('video_provider', 20)->nullable();     // youtube, instagram, tiktok… (iframe, sem hospedar)
            $t->string('video_id', 120)->nullable();
            $t->string('video_url', 300)->nullable();
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        // CRM da marcenaria: cada cliente pertence a um tenant
        Schema::create('mc_customers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('name', 120);
            $t->text('email')->nullable();                    // criptografado
            $t->text('phone')->nullable();                    // criptografado
            $t->foreignId('municipality_id')->nullable()->constrained();
            $t->string('neighborhood', 80)->nullable();
            $t->string('source', 12)->default('marketplace'); // marketplace | manual | indicacao | redes
            $t->json('tags')->nullable();
            $t->text('notes')->nullable();
            $t->timestamp('last_contact_at')->nullable();
            $t->timestamps();
            $t->unique(['workshop_id', 'user_id']);
        });

        // Pedido de orçamento (lead) feito pela vitrine
        Schema::create('mc_quote_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('customer_user_id')->constrained('users');
            $t->foreignId('customer_id')->nullable()->constrained('mc_customers')->nullOnDelete();
            $t->unsignedBigInteger('project_id')->nullable(); // liga ao projeto da IA (fase 2)
            $t->string('title', 120);
            $t->text('description');
            $t->string('category', 30)->nullable();
            $t->string('budget_range', 20)->nullable();       // ate_2k | 2k_5k | 5k_10k | 10k_20k | acima_20k | nao_sei
            $t->foreignId('municipality_id')->nullable()->constrained();
            $t->string('neighborhood', 80)->nullable();
            $t->date('desired_date')->nullable();
            $t->string('status', 16)->default('new');        // new | contacted | visit_scheduled | quoted | won | lost | cancelled
            $t->string('lost_reason', 200)->nullable();
            $t->timestamps();
            $t->index(['workshop_id', 'status']);
            $t->index(['customer_user_id', 'created_at']);
        });

        // Agenda de visitas técnicas: janelas semanais da marcenaria + visitas marcadas
        Schema::create('mc_availability', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->unsignedTinyInteger('weekday');               // 0 domingo … 6 sábado
            $t->time('start_time');
            $t->time('end_time');
            $t->unsignedSmallInteger('slot_minutes')->default(60);
        });

        Schema::create('mc_visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('quote_request_id')->nullable()->constrained('mc_quote_requests')->nullOnDelete();
            $t->foreignId('customer_user_id')->constrained('users');
            $t->timestamp('starts_at');
            $t->timestamp('ends_at');
            $t->text('address');                              // criptografado
            $t->string('status', 12)->default('requested');   // requested | confirmed | done | cancelled
            $t->string('notes', 500)->nullable();
            $t->string('cancel_reason', 200)->nullable();
            $t->timestamps();
            $t->index(['workshop_id', 'starts_at']);
        });

        // Conversas de negócio (cliente ↔ marcenaria, por pedido de orçamento, projeto ou pedido)
        Schema::create('mc_conversations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workshop_id')->constrained('mc_workshops')->cascadeOnDelete();
            $t->foreignId('customer_user_id')->constrained('users');
            $t->string('subject_type', 16)->nullable();       // quote_request | project | order
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('title', 120)->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->unsignedInteger('customer_unread')->default(0);
            $t->unsignedInteger('workshop_unread')->default(0);
            $t->timestamps();
            $t->unique(['workshop_id', 'customer_user_id', 'subject_type', 'subject_id']);
            $t->index(['customer_user_id', 'last_message_at']);
        });

        Schema::create('mc_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('mc_conversations')->cascadeOnDelete();
            $t->foreignId('sender_user_id')->constrained('users');
            $t->string('sender_side', 10);                    // customer | workshop
            $t->string('kind', 10)->default('text');          // text | image | audio | video | file | project | approval
            $t->text('body')->nullable();
            $t->string('attachment_path')->nullable();        // disco privado
            $t->string('attachment_mime', 80)->nullable();
            $t->unsignedInteger('attachment_bytes')->nullable();
            $t->json('meta')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['conversation_id', 'id']);
        });

        ForeignKeyIndexer::run(['mc_settings', 'mc_workshops', 'mc_workshop_specialty', 'mc_workshop_members', 'mc_professional_profiles', 'mc_services', 'mc_portfolios',
            'mc_portfolio_media', 'mc_customers', 'mc_quote_requests', 'mc_availability', 'mc_visits', 'mc_conversations', 'mc_messages']);
    }

    public function down(): void
    {
        foreach (['mc_messages', 'mc_conversations', 'mc_visits', 'mc_availability', 'mc_quote_requests', 'mc_customers', 'mc_portfolio_media', 'mc_portfolios',
            'mc_services', 'mc_professional_profiles', 'mc_workshop_members', 'mc_workshop_specialty', 'mc_workshops', 'mc_specialties', 'mc_plans', 'mc_settings'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
