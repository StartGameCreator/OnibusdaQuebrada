<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Imóveis da Quebrada (ADR-035): anúncios de venda e aluguel, fotos em WebP, contatos
 * (leads), favoritos e denúncias. Valores em centavos. Anúncio só vai ao ar depois da
 * moderação e expira em listing_days (renovável).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Quem anuncia: proprietário (particular), corretor ou imobiliária
        Schema::create('property_advertisers', function (Blueprint $table) {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                                   // owner | broker | agency
            $table->string('display_name', 80);
            $table->string('creci', 20)->nullable();                      // corretor/imobiliária: CRECI informado
            $table->timestamp('creci_verified_at')->nullable();           // conferido pela moderação
            $table->text('phone')->nullable();                            // criptografado
            $table->boolean('whatsapp')->default(true);
            $table->string('logo_path')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 140);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 6);                                 // sale | rent
            $table->string('type', 20);                                   // apartment | house | condo_house | kitnet | room | land | commercial | farm
            $table->string('title', 120);
            $table->text('description');
            $table->unsignedBigInteger('price_cents');
            $table->unsignedBigInteger('condo_fee_cents')->nullable();
            $table->unsignedBigInteger('iptu_cents')->nullable();         // anual
            $table->unsignedInteger('area_m2')->nullable();               // útil / construída
            $table->unsignedInteger('land_area_m2')->nullable();
            $table->unsignedTinyInteger('bedrooms')->default(0);
            $table->unsignedTinyInteger('suites')->default(0);
            $table->unsignedTinyInteger('bathrooms')->default(0);
            $table->unsignedTinyInteger('parking')->default(0);
            $table->boolean('furnished')->default(false);
            $table->boolean('pets')->default(false);
            $table->boolean('accepts_financing')->default(false);
            $table->json('amenities')->nullable();                        // lista fechada (piscina, portaria…)
            $table->foreignId('municipality_id')->constrained();
            $table->foreignId('administrative_region_id')->nullable()->constrained()->nullOnDelete();
            $table->string('neighborhood', 80)->nullable();
            $table->string('street', 120)->nullable();
            $table->string('number', 12)->nullable();
            $table->string('complement', 60)->nullable();
            $table->string('postal_code', 9)->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->boolean('show_exact_location')->default(false);       // senão, só bairro e área aproximada
            $table->string('status', 12)->default('draft');               // draft | pending | published | rejected | paused | closed | expired
            $table->string('rejection_reason', 255)->nullable();
            $table->string('closed_reason', 10)->nullable();              // sold | rented | other
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('featured_until')->nullable();              // destaque (definido no painel, nunca no código)
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('leads_count')->default(0);
            $table->unsignedBigInteger('cover_photo_id')->nullable();
            $table->timestamps();
            $table->index(['status', 'purpose', 'type', 'municipality_id']);
            $table->index(['status', 'price_cents']);
            $table->index(['status', 'published_at']);
            $table->index(['lat', 'lng']);
            $table->index('user_id');
        });

        // Fotos: o original é convertido em WebP (480/960/1600 px) e descartado
        Schema::create('property_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->uuid('uuid')->unique();
            $table->unsignedSmallInteger('position')->default(0);
            $table->string('status', 12)->default('processing');          // processing | ready | failed
            $table->string('tmp_path')->nullable();                       // original até a conversão
            $table->json('widths')->nullable();                           // versões geradas
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('original_bytes')->nullable();
            $table->unsignedInteger('webp_bytes')->nullable();            // soma das versões
            $table->string('caption', 120)->nullable();
            $table->text('placeholder')->nullable();                      // miniatura borrada (data URI ~300 bytes) para carregar a página sem salto
            $table->string('error', 255)->nullable();
            $table->timestamps();
            $table->index(['property_id', 'position']);
        });

        // Contatos de interessados
        Schema::create('property_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->string('email', 120)->nullable();
            $table->text('phone')->nullable();                            // criptografado
            $table->text('message');
            $table->string('channel', 10)->default('form');               // form | whatsapp (clique)
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['property_id', 'created_at']);
        });

        Schema::create('property_favorites', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['user_id', 'property_id']);
        });

        Schema::create('property_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason', 20);                                 // scam | wrong_info | unavailable | duplicate | offensive | other
            $table->string('details', 500)->nullable();
            $table->string('status', 10)->default('open');                // open | resolved
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_reports');
        Schema::dropIfExists('property_favorites');
        Schema::dropIfExists('property_leads');
        Schema::dropIfExists('property_photos');
        Schema::dropIfExists('properties');
        Schema::dropIfExists('property_advertisers');
    }
};
