<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cultura da Quebrada (ADR-039): rede social da cultura independente do DF e Entorno.
 * Catálogo de perfis (bandas, músicos, compositores, artesãos, artistas plásticos…), links
 * para redes e plataformas, posts, curtidas, comentários, seguir, grupos, agenda de shows,
 * pedidos de orçamento (cachê "a partir de", informado pelo artista) e projetos de incentivo à
 * cultura com assessoria (valores do serviço só no banco).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Participante da rede (16+ declarado). Quem tem perfil de artista também é participante.
        Schema::create('culture_members', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('display_name', 60);
            $table->string('age_band', 5);                                  // 16-17 | 18+
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->timestamp('banned_at')->nullable();
            $table->string('ban_reason', 255)->nullable();
            $table->timestamps();
        });

        // Mídias (WebP) de perfil, posts, shows e grupos
        Schema::create('culture_media', function (Blueprint $table) {
            $table->id();
            $table->string('owner_type', 10);                               // profile | post | show | group
            $table->unsignedBigInteger('owner_id');
            $table->string('role', 10)->default('gallery');                 // avatar | cover | gallery
            $table->uuid('uuid')->unique();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 12)->default('processing');
            $table->string('tmp_path')->nullable();
            $table->json('widths')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('original_bytes')->nullable();
            $table->unsignedInteger('webp_bytes')->nullable();
            $table->text('placeholder')->nullable();
            $table->string('alt', 160)->nullable();                         // descrição da imagem (acessibilidade)
            $table->string('error', 255)->nullable();
            $table->timestamps();
            $table->index(['owner_type', 'owner_id', 'role', 'position']);
        });

        Schema::create('culture_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('slug', 60)->unique();                           // cultura.daquebrada.app.br/@slug
            $table->string('kind', 14);                                     // band | musician | singer | composer | dj | producer | artisan | visual_artist | …
            $table->string('name', 80);
            $table->string('headline', 140)->nullable();
            $table->text('bio')->nullable();
            $table->json('tags')->nullable();                               // gêneros/linguagens (lista fechada)
            $table->json('members')->nullable();                            // banda/coletivo: [{name, role}]
            $table->unsignedSmallInteger('since_year')->nullable();
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('available_for_hire')->default(false);
            $table->unsignedBigInteger('fee_from_cents')->nullable();       // cachê "a partir de" (informado pelo artista)
            $table->unsignedBigInteger('fee_to_cents')->nullable();
            $table->string('fee_notes', 200)->nullable();                   // "som próprio, 2 h de show"
            $table->unsignedBigInteger('avatar_media_id')->nullable();
            $table->unsignedBigInteger('cover_media_id')->nullable();
            $table->string('status', 10)->default('active');                // active | suspended
            $table->string('suspended_reason', 255)->nullable();
            $table->timestamp('verified_at')->nullable();                   // conferido pela moderação
            $table->unsignedInteger('followers_count')->default(0);
            $table->unsignedInteger('posts_count')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
            $table->index(['status', 'kind', 'municipality_id']);
            $table->index(['status', 'available_for_hire', 'fee_from_cents']);
        });

        // Redes sociais e plataformas de música/vídeo (quantas o artista quiser, lista fechada de domínios)
        Schema::create('culture_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('culture_profile_id')->constrained()->cascadeOnDelete();
            $table->string('platform', 16);
            $table->string('url', 255);
            $table->unsignedSmallInteger('position')->default(0);
            $table->boolean('featured')->default(false);                    // player em destaque no perfil
        });

        Schema::create('culture_groups', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 70)->unique();
            $table->string('name', 80);
            $table->string('description', 500);
            $table->text('rules')->nullable();
            $table->json('tags')->nullable();
            $table->string('visibility', 8)->default('public');             // public | closed (entrada aprovada, posts só para membros)
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('avatar_media_id')->nullable();
            $table->unsignedInteger('members_count')->default(1);
            $table->unsignedInteger('posts_count')->default(0);
            $table->string('status', 10)->default('active');                // active | suspended
            $table->timestamps();
        });

        Schema::create('culture_group_members', function (Blueprint $table) {
            $table->foreignId('culture_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10)->default('member');                  // owner | moderator | member
            $table->string('status', 8)->default('active');                 // active | pending | banned
            $table->timestamps();
            $table->primary(['culture_group_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('culture_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('culture_profile_id')->nullable()->constrained()->cascadeOnDelete();   // post do artista
            $table->foreignId('culture_group_id')->nullable()->constrained()->cascadeOnDelete();     // post no grupo
            $table->string('kind', 10)->default('post');                    // post | work | release | show
            $table->text('body');
            $table->string('work_title', 120)->nullable();                  // obra/peça/faixa
            $table->string('link_url', 255)->nullable();                    // um link de plataforma permitida (vira player)
            $table->string('link_platform', 16)->nullable();
            $table->unsignedBigInteger('show_id')->nullable();
            $table->string('status', 8)->default('visible');                // visible | hidden
            $table->string('hidden_reason', 255)->nullable();
            $table->unsignedInteger('likes_count')->default(0);
            $table->unsignedInteger('comments_count')->default(0);
            $table->boolean('comments_closed')->default(false);
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index(['culture_profile_id', 'created_at']);
            $table->index(['culture_group_id', 'created_at']);
        });

        Schema::create('culture_likes', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('culture_post_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'culture_post_id']);
        });

        Schema::create('culture_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('culture_post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('body', 1000);
            $table->string('status', 8)->default('visible');
            $table->timestamps();
            $table->index(['culture_post_id', 'created_at']);
        });

        Schema::create('culture_follows', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('culture_profile_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'culture_profile_id']);
        });

        Schema::create('culture_shows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('culture_profile_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->dateTime('starts_at');
            $table->string('venue', 120);
            $table->string('address', 160)->nullable();
            $table->foreignId('municipality_id')->constrained();
            $table->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->boolean('free')->default(false);
            $table->string('ticket_info', 120)->nullable();
            $table->string('ticket_url', 255)->nullable();                  // https
            $table->string('status', 10)->default('published');             // published | cancelled | hidden
            $table->unsignedInteger('going_count')->default(0);
            $table->timestamps();
            $table->index(['status', 'starts_at']);
        });

        Schema::create('culture_show_rsvps', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('culture_show_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'culture_show_id']);
        });

        // Pedido de orçamento para contratar o artista
        Schema::create('culture_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('culture_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();  // quem pede
            $table->string('event_type', 12);
            $table->date('event_date');
            $table->foreignId('municipality_id')->constrained();
            $table->string('venue', 120)->nullable();
            $table->unsignedInteger('audience')->nullable();
            $table->unsignedSmallInteger('duration_min')->nullable();
            $table->unsignedBigInteger('budget_cents')->nullable();
            $table->text('message');
            $table->string('contact_name', 80);
            $table->text('contact_phone')->nullable();                     // criptografado
            $table->string('contact_email', 120)->nullable();
            $table->string('status', 10)->default('new');                   // new | replied | accepted | declined | cancelled
            $table->text('reply')->nullable();
            $table->unsignedBigInteger('quote_cents')->nullable();          // valor proposto pelo artista
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['culture_profile_id', 'status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('culture_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('target_type', 10);                              // profile | post | comment | group | show
            $table->unsignedBigInteger('target_id');
            $table->string('reason', 20);
            $table->string('details', 500)->nullable();
            $table->json('snapshot')->nullable();                           // cópia do conteúdo no momento da denúncia
            $table->string('status', 10)->default('open');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        // Projetos de incentivo à cultura (Rouanet, PNAB, FAC-DF, LIC-DF, editais municipais…)
        Schema::create('culture_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('culture_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 150);
            $table->string('program', 12);                                  // rouanet | pnab | fac_df | lic_df | municipal | private | other
            $table->string('call_name', 150)->nullable();                   // nome/número do edital
            $table->date('call_deadline')->nullable();
            $table->string('area', 20);
            $table->text('summary')->nullable();
            $table->text('objectives')->nullable();
            $table->text('justification')->nullable();
            $table->text('target_audience')->nullable();
            $table->text('accessibility')->nullable();
            $table->text('democratization')->nullable();                    // acesso/contrapartida social
            $table->text('communication')->nullable();
            $table->date('start_month')->nullable();
            $table->unsignedSmallInteger('duration_months')->nullable();
            $table->json('budget')->nullable();                             // [{category, description, unit, qty, unit_cents}]
            $table->json('schedule')->nullable();                           // [{stage, from, to, activities}]
            $table->json('team')->nullable();                               // [{name, role, bio}]
            $table->json('checklist')->nullable();                          // documentos já reunidos
            $table->unsignedBigInteger('total_cents')->default(0);
            $table->string('status', 12)->default('draft');                 // draft | advising | ready | submitted | approved | not_approved | archived
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        // Planos do serviço de assessoria: nome, descrição e preço definidos no painel (nunca no código)
        Schema::create('culture_service_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('description', 600);
            $table->unsignedBigInteger('price_cents')->nullable();          // null = "sob consulta"
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('culture_advisories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('culture_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('culture_service_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('requested');             // requested | accepted | in_progress | done | cancelled
            $table->unsignedBigInteger('quote_cents')->nullable();          // orçamento da equipe para este projeto
            $table->string('stage', 20)->nullable();                        // etapa atual (diagnóstico, escrita, orçamento, revisão, inscrição, prestação de contas)
            $table->text('request_message')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('culture_project_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('culture_project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->boolean('internal')->default(false);                    // só a equipe vê
            $table->timestamp('created_at')->useCurrent();
            $table->index(['culture_project_id', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['culture_project_notes', 'culture_advisories', 'culture_service_plans', 'culture_projects', 'culture_reports', 'culture_bookings', 'culture_show_rsvps',
            'culture_shows', 'culture_follows', 'culture_comments', 'culture_likes', 'culture_posts', 'culture_group_members', 'culture_groups', 'culture_links',
            'culture_profiles', 'culture_media', 'culture_members'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
