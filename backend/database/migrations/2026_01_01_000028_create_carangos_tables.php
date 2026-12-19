<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Carangos da Quebrada (ADR-037): compra e venda de carros, motos, caminhões e utilitários.
 * Particulares e revendas (CNPJ conferido pela moderação). Fotos em WebP, contatos (leads),
 * favoritos e denúncias. Valores em centavos. A placa completa nunca é pública.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('car_brands', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->json('types');                                        // car | motorcycle | truck | van
            $table->boolean('popular')->default(false);                   // atalho na capa
            $table->boolean('is_active')->default(true);
        });

        // Quem anuncia: particular ou revenda
        Schema::create('car_advertisers', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('kind', 8);                                    // private | dealer
            $table->string('display_name', 80);
            $table->string('slug', 90)->nullable();                       // página da revenda
            $table->string('cnpj', 14)->nullable();                       // revenda: só dígitos, dígito verificador conferido
            $table->timestamp('cnpj_verified_at')->nullable();            // conferido pela moderação
            $table->text('phone')->nullable();                            // criptografado; vai só no link do WhatsApp
            $table->boolean('whatsapp')->default(true);
            $table->string('address', 160)->nullable();                   // revenda: endereço da loja (público)
            $table->string('hours', 120)->nullable();
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('adult_confirmed_at')->nullable();
            $table->timestamp('terms_accepted_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_reason', 255)->nullable();
            $table->timestamps();
            $table->index(['kind', 'cnpj_verified_at']);
        });

        Schema::create('car_listings', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 140);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);                                   // car | motorcycle | truck | van
            $table->string('condition', 4)->default('used');              // used | new (0 km só revenda)
            $table->foreignId('car_brand_id')->constrained();
            $table->string('model', 60);
            $table->string('version', 80)->nullable();
            $table->unsignedSmallInteger('year_manufacture');
            $table->unsignedSmallInteger('year_model');
            $table->unsignedInteger('km')->default(0);
            $table->string('fuel', 10);
            $table->string('transmission', 10)->nullable();
            $table->string('body', 12)->nullable();
            $table->string('color', 12)->nullable();
            $table->unsignedTinyInteger('doors')->nullable();
            $table->unsignedSmallInteger('engine_cc')->nullable();        // motos: cilindrada
            $table->text('plate')->nullable();                            // criptografada; só para a moderação achar duplicados/clones
            $table->string('plate_hash', 64)->nullable();                 // hash para comparar sem revelar
            $table->unsignedTinyInteger('plate_final')->nullable();       // final da placa (público, útil para rodízio/IPVA)
            $table->string('title', 120);
            $table->text('description');
            $table->unsignedBigInteger('price_cents');
            $table->boolean('negotiable')->default(true);
            $table->boolean('accepts_trade')->default(false);
            $table->boolean('accepts_financing')->default(false);
            $table->json('features')->nullable();                         // lista fechada (ar, direção, multimídia…)
            $table->json('history')->nullable();                          // declarado pelo anunciante (único dono, IPVA pago, leilão…)
            $table->string('fipe_code', 10)->nullable();                  // código FIPE (consulta opcional)
            $table->foreignId('municipality_id')->constrained();
            $table->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $table->string('neighborhood', 80)->nullable();
            $table->decimal('lat', 10, 7)->nullable();                    // arredondado; só área aproximada é pública
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('status', 10)->default('draft');               // draft | review | published | rejected | paused | sold | expired
            $table->json('review_reasons')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('featured_until')->nullable();              // destaque (definido no painel, nunca no código)
            $table->unsignedBigInteger('cover_photo_id')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('leads_count')->default(0);
            $table->timestamps();
            $table->index(['status', 'type', 'car_brand_id', 'model']);
            $table->index(['status', 'price_cents']);
            $table->index(['status', 'year_model']);
            $table->index(['status', 'published_at']);
            $table->index('plate_hash');
            $table->index('user_id');
        });

        Schema::create('car_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_listing_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 12)->default('processing');          // processing | ready | failed
            $table->string('tmp_path')->nullable();
            $table->json('widths')->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('original_bytes')->nullable();
            $table->unsignedInteger('webp_bytes')->nullable();
            $table->text('placeholder')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamps();
            $table->index(['car_listing_id', 'position']);
        });

        // Contatos: formulário (com proposta e carro na troca opcionais) e clique no WhatsApp
        Schema::create('car_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->string('email', 120)->nullable();
            $table->text('phone')->nullable();                            // criptografado
            $table->text('message');
            $table->unsignedBigInteger('offer_cents')->nullable();
            $table->string('trade_vehicle', 120)->nullable();
            $table->boolean('wants_financing')->default(false);
            $table->string('channel', 10)->default('form');               // form | whatsapp
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['car_listing_id', 'created_at']);
        });

        Schema::create('car_favorites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('car_listing_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'car_listing_id']);
        });

        Schema::create('car_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('car_listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 20);
            $table->string('details', 500)->nullable();
            $table->string('status', 10)->default('open');
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('car_reports');
        Schema::dropIfExists('car_favorites');
        Schema::dropIfExists('car_leads');
        Schema::dropIfExists('car_photos');
        Schema::dropIfExists('car_listings');
        Schema::dropIfExists('car_advertisers');
        Schema::dropIfExists('car_brands');
    }
};
