<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Eventos da Quebrada (ADR-056): portal de coberturas de festas e agenda de eventos.
 * Publicam: a equipe (Editor/Repórter do portal), fotógrafos parceiros e produtores aprovados.
 * Fotos em WebP (480/960/1600/2400, sem metadados), mesmo conversor dos outros portais.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Fotógrafos e produtores cadastrados (aprovados pela equipe)
        Schema::create('ev_partners', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('kind', 12);                          // photographer | producer
            $t->string('slug', 120)->unique();
            $t->string('name', 120);
            $t->string('bio', 600)->nullable();
            $t->string('instagram', 40)->nullable();         // só o @usuário
            $t->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('avatar_media_id')->nullable();
            $t->string('status', 12)->default('pending');    // pending | approved | rejected | suspended
            $t->string('review_note', 300)->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'kind']);
        });

        // Agenda: próximos eventos
        Schema::create('ev_events', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 160)->unique();
            $t->string('title', 160);
            $t->text('description')->nullable();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->nullable();
            $t->string('venue', 140);
            $t->string('address', 200)->nullable();
            $t->foreignId('municipality_id')->constrained();
            $t->decimal('lat', 8, 5)->nullable();
            $t->decimal('lng', 8, 5)->nullable();
            $t->string('price_text', 80)->nullable();        // "Grátis", "R$ 20 antecipado"
            $t->string('ticket_url', 300)->nullable();       // só plataformas de ingresso conhecidas
            $t->json('genres')->nullable();
            $t->string('age_rating', 4)->nullable();         // L, 14, 16, 18
            $t->unsignedBigInteger('flyer_media_id')->nullable();
            $t->foreignId('partner_id')->nullable()->constrained('ev_partners')->nullOnDelete();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 12)->default('pending');    // draft | pending | published | rejected | cancelled
            $t->string('review_note', 300)->nullable();
            $t->boolean('featured')->default(false);
            $t->unsignedInteger('views')->default(0);
            $t->timestamps();
            $t->index(['status', 'starts_at']);
            $t->index('municipality_id');
        });

        // Coberturas: reportagem (texto), vídeo e galeria de fotos
        Schema::create('ev_coverages', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 160)->unique();
            $t->string('title', 160);
            $t->string('subtitle', 240)->nullable();
            $t->longText('body')->nullable();                // Markdown restrito
            $t->foreignId('event_id')->nullable()->constrained('ev_events')->nullOnDelete();
            $t->string('venue', 140)->nullable();
            $t->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $t->date('happened_on');
            $t->string('video_provider', 20)->nullable();
            $t->string('video_ref', 300)->nullable();
            $t->unsignedBigInteger('cover_media_id')->nullable();
            $t->foreignId('partner_id')->nullable()->constrained('ev_partners')->nullOnDelete();
            $t->string('photographer_credit', 160)->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('status', 12)->default('draft');     // draft | pending | published | rejected
            $t->string('review_note', 300)->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('published_at')->nullable();
            $t->boolean('featured')->default(false);
            $t->boolean('comments_enabled')->default(true);
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('likes_count')->default(0);
            $t->unsignedInteger('comments_count')->default(0);
            $t->unsignedInteger('photos_count')->default(0);
            $t->timestamps();
            $t->index(['status', 'published_at']);
            $t->index(['municipality_id', 'happened_on']);
        });

        // Fotos (galeria, capa, flyer, avatar) em WebP
        Schema::create('ev_media', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type', 12);                    // coverage | event | partner
            $t->unsignedBigInteger('owner_id');
            $t->string('role', 10);                          // photo | flyer | avatar
            $t->uuid('uuid')->unique();
            $t->unsignedInteger('position')->default(0);
            $t->string('status', 12)->default('processing'); // processing | ready | failed
            $t->string('tmp_path')->nullable();
            $t->json('widths')->nullable();
            $t->unsignedInteger('width')->nullable();
            $t->unsignedInteger('height')->nullable();
            $t->unsignedInteger('original_bytes')->nullable();
            $t->unsignedInteger('webp_bytes')->nullable();
            $t->text('placeholder')->nullable();
            $t->string('caption', 200)->nullable();
            $t->string('error', 255)->nullable();
            $t->timestamp('hidden_at')->nullable();          // fora do ar (pedido de remoção / moderação)
            $t->string('hidden_reason', 40)->nullable();
            $t->unsignedInteger('likes_count')->default(0);
            $t->unsignedInteger('downloads')->default(0);
            $t->unsignedInteger('tags_count')->default(0);
            $t->timestamps();
            $t->index(['owner_type', 'owner_id', 'role', 'position']);
        });

        // "Me achei!": a pessoa se marca numa foto (só ela vê a lista das fotos dela)
        Schema::create('ev_photo_tags', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ev_media_id')->constrained('ev_media')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['ev_media_id', 'user_id']);
            $t->index('user_id');
        });

        // Pedidos de remoção de foto (LGPD: a foto sai do ar na hora até a equipe decidir)
        Schema::create('ev_removals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ev_media_id')->constrained('ev_media')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->text('contact');                             // e-mail ou telefone (criptografado)
            $t->string('reason', 20);                        // me_appears | minor | intimate | offensive | copyright | other
            $t->string('message', 600)->nullable();
            $t->string('status', 12)->default('pending');    // pending | removed | restored
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('handled_at')->nullable();
            $t->string('ip_hash', 64)->nullable();
            $t->timestamps();
            $t->index('status');
        });

        Schema::create('ev_likes', function (Blueprint $t) {
            $t->id();
            $t->string('target_type', 10);                   // coverage | photo
            $t->unsignedBigInteger('target_id');
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['target_type', 'target_id', 'user_id']);
        });

        Schema::create('ev_comments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ev_coverage_id')->constrained('ev_coverages')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('body', 600);
            $t->string('status', 10)->default('visible');    // visible | hidden
            $t->unsignedSmallInteger('reports')->default(0);
            $t->timestamps();
            $t->index(['ev_coverage_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['ev_comments', 'ev_likes', 'ev_removals', 'ev_photo_tags', 'ev_media', 'ev_coverages', 'ev_events', 'ev_partners'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
