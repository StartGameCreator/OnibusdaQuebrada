<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notícias da cultura por RSS de sites oficiais (ADR-042).
 * A equipe cadastra as fontes (só domínios de governo da lista em config); o sistema lê o feed
 * periodicamente e guarda título, resumo curto e link para a íntegra na fonte. Não copia a matéria.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('culture_news_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('feed_url', 500);
            $table->char('feed_hash', 64)->unique();                     // sha256 da URL normalizada
            $table->string('site_url', 500)->nullable();
            $table->string('scope', 12)->default('federal');            // federal | estadual | municipal | outro
            $table->char('uf', 2)->nullable()->index();
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->string('segment', 20)->nullable();                  // segmento PNAB, se a fonte for de um só
            $table->json('include_keywords')->nullable();               // só itens com alguma destas palavras
            $table->json('exclude_keywords')->nullable();               // descarta itens com estas palavras
            $table->unsignedSmallInteger('fetch_every_minutes')->default(60);
            $table->boolean('is_active')->default(true);
            $table->string('status', 16)->default('new');               // new | ok | error | paused
            $table->string('last_error', 300)->nullable();
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->timestamp('last_fetched_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('next_fetch_at')->nullable()->index();
            $table->string('etag', 200)->nullable();
            $table->string('last_modified', 100)->nullable();
            $table->unsignedInteger('items_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('culture_news_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('culture_news_source_id')->constrained()->cascadeOnDelete();
            $table->char('guid_hash', 64);
            $table->string('title', 300);
            $table->string('summary', 420)->nullable();
            $table->string('url', 700);
            $table->json('categories')->nullable();
            $table->timestamp('published_at')->index();
            $table->string('status', 10)->default('visible');           // visible | hidden
            $table->string('hidden_reason', 200)->nullable();
            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamps();
            $table->unique(['culture_news_source_id', 'guid_hash']);
            $table->index(['status', 'published_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('culture_news_items');
        Schema::dropIfExists('culture_news_sources');
    }
};
