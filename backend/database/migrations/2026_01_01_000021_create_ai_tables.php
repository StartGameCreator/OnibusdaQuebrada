<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Credencial do Gemini de cada jornalista: conta Google (OAuth) ou chave de API própria.
        // Tokens e chave ficam criptografados (cast encrypted) e nunca voltam ao navegador.
        Schema::create('ai_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('mode', 15);                       // google_oauth, api_key
            $table->string('google_email', 191)->nullable();
            $table->text('refresh_token')->nullable();
            $table->text('access_token')->nullable();
            $table->timestamp('access_expires_at')->nullable();
            $table->text('api_key')->nullable();
            $table->string('scopes', 500)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        // Registro de uso (auditoria e custo). Guarda o tipo de pedido e o consumo, não o texto.
        Schema::create('ai_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('news_article_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 20);                     // research, draft, headlines, review, factcheck
            $table->string('model', 60);
            $table->string('mode', 15);
            $table->boolean('grounded')->default(false);
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->string('status', 10)->default('ok');     // ok, error
            $table->string('error', 300)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'created_at']);
        });

        Schema::table('news_articles', function (Blueprint $table) {
            // Transparência: a matéria usou o assistente de IA (sempre revisada pela redação)
            $table->boolean('ai_assisted')->default(false)->after('is_sponsored');
        });
    }

    public function down(): void
    {
        Schema::table('news_articles', fn (Blueprint $t) => $t->dropColumn('ai_assisted'));
        Schema::dropIfExists('ai_requests');
        Schema::dropIfExists('ai_credentials');
    }
};
