<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Portal Notícias da Quebrada (noticias.daquebrada.app.br)
        Schema::create('news_categories', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 60);
            $table->string('description', 255)->nullable();
            $table->string('color', 7)->default('#FFD500');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('news_articles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 140)->unique();
            $table->string('title', 160);
            $table->string('subtitle', 300)->nullable();
            $table->longText('body');                                   // Markdown restrito (renderizado sem HTML bruto)
            $table->foreignId('news_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('byline', 120)->nullable();                  // assinatura exibida (padrão: nome do autor)
            $table->foreignId('editor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 15)->default('draft');            // draft, review, scheduled, published, archived
            $table->timestamp('published_at')->nullable();
            $table->string('cover_path', 255)->nullable();
            $table->string('cover_caption', 200)->nullable();
            $table->string('cover_credit', 120)->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_breaking')->default(false);             // plantão / urgente
            $table->boolean('is_sponsored')->default(false);            // conteúdo patrocinado, sempre identificado
            $table->string('source_name', 120)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->json('tags')->nullable();
            $table->text('correction_note')->nullable();                // errata pública
            $table->timestamp('corrected_at')->nullable();
            $table->string('review_note', 500)->nullable();             // observação interna do editor
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'published_at']);
            $table->index(['news_category_id', 'status', 'published_at']);
        });

        // Visualizações agregadas por dia (sem identificar leitores)
        Schema::create('news_article_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('news_article_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedInteger('total')->default(0);
            $table->unique(['news_article_id', 'day']);
        });

        // "Envie sua pauta": sugestões de leitores, vistas só pela redação
        Schema::create('news_tips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 160);
            $table->text('body');
            $table->string('location', 160)->nullable();
            $table->foreignId('municipality_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('contact_allowed')->default(false);         // a redação pode entrar em contato pelo e-mail da conta
            $table->string('status', 15)->default('new');              // new, in_progress, used, discarded
            $table->foreignId('news_article_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('news_tips');
        Schema::dropIfExists('news_article_views');
        Schema::dropIfExists('news_articles');
        Schema::dropIfExists('news_categories');
    }
};
