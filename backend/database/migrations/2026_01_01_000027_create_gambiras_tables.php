<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gambiras da Quebrada (ADR-036): classificados de compra, venda, troca ("gambira") e doação.
 * Sem veículos e sem imóveis (projetos próprios). Fotos em WebP, chat por anúncio com proposta
 * de preço e de troca, avaliações depois do negócio fechado, denúncias e moderação.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gambira_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->string('icon', 30);                                   // nome do ícone Lucide
            $table->boolean('services')->default(false);                  // categoria de serviços (sem estado de conservação)
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
        });

        Schema::create('gambira_profiles', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('display_name', 60);
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('adult_confirmed_at');                      // declarou ter 18 anos ou mais
            $table->timestamp('terms_accepted_at');
            $table->decimal('rating', 3, 2)->nullable();
            $table->unsignedInteger('ratings_count')->default(0);
            $table->unsignedInteger('deals_count')->default(0);
            $table->timestamp('banned_at')->nullable();
            $table->string('ban_reason', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('gambira_listings', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gambira_category_id')->constrained();
            $table->string('deal', 10);                                   // sale | trade | donation | service
            $table->string('title', 80);
            $table->text('description');
            $table->unsignedBigInteger('price_cents')->nullable();        // venda/serviço
            $table->boolean('negotiable')->default(true);
            $table->boolean('accepts_trade')->default(false);             // venda que também aceita gambira
            $table->string('trade_wishes', 300)->nullable();              // o que topa receber na troca
            $table->string('condition', 10)->nullable();                  // new | like_new | good | used | for_parts
            $table->json('delivery')->nullable();                         // meet | deliver | ship
            $table->foreignId('municipality_id')->constrained();
            $table->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $table->string('neighborhood', 80)->nullable();
            $table->decimal('lat', 10, 7)->nullable();                    // só para distância/encontro; no site sempre aproximado
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('status', 10)->default('active');              // review | active | paused | sold | expired | removed
            $table->json('review_reasons')->nullable();                   // por que foi para análise
            $table->string('removed_reason', 255)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('bumped_at')->nullable();                   // "subir anúncio"
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('featured_until')->nullable();
            $table->unsignedBigInteger('cover_photo_id')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('chats_count')->default(0);
            $table->timestamps();
            $table->index(['status', 'gambira_category_id', 'municipality_id']);
            $table->index(['status', 'bumped_at']);
            $table->index(['status', 'price_cents']);
            $table->index('user_id');
        });

        Schema::create('gambira_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gambira_listing_id')->constrained()->cascadeOnDelete();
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
            $table->string('error', 255)->nullable();
            $table->timestamps();
        });

        // Chat por anúncio (comprador ↔ anunciante)
        Schema::create('gambira_chats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gambira_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('buyer_read_id')->default(0);
            $table->unsignedBigInteger('seller_read_id')->default(0);
            $table->unsignedBigInteger('last_message_id')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('deal_closed_at')->nullable();              // anunciante marcou "vendi/troquei com esta pessoa"
            $table->boolean('buyer_archived')->default(false);
            $table->boolean('seller_archived')->default(false);
            $table->timestamps();
            $table->unique(['gambira_listing_id', 'buyer_id']);
            $table->index(['buyer_id', 'last_message_at']);
            $table->index(['seller_id', 'last_message_at']);
        });

        Schema::create('gambira_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gambira_chat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();   // null = aviso do sistema
            $table->string('kind', 12)->default('text');                  // text | offer | trade | system
            $table->text('body')->nullable();                             // criptografado
            $table->unsignedBigInteger('offer_cents')->nullable();
            $table->foreignId('trade_listing_id')->nullable()->constrained('gambira_listings')->nullOnDelete();
            $table->string('answer', 10)->nullable();                     // proposta: accepted | declined
            $table->timestamp('created_at')->useCurrent();
            $table->index(['gambira_chat_id', 'id']);
        });

        Schema::create('gambira_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gambira_chat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('to_user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedTinyInteger('stars');
            $table->string('comment', 300)->nullable();
            $table->timestamps();
            $table->unique(['gambira_chat_id', 'from_user_id']);
            $table->index('to_user_id');
        });

        Schema::create('gambira_favorites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('gambira_listing_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'gambira_listing_id']);
        });

        Schema::create('gambira_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('gambira_listing_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('gambira_chat_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('reported_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 20);                                 // scam | prohibited | wrong_category | offensive | harassment | other
            $table->string('details', 500)->nullable();
            $table->json('evidence')->nullable();                         // trecho do chat, se for denúncia de conversa
            $table->string('status', 10)->default('open');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['gambira_reports', 'gambira_favorites', 'gambira_reviews', 'gambira_messages', 'gambira_chats', 'gambira_photos', 'gambira_listings', 'gambira_profiles', 'gambira_categories'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
