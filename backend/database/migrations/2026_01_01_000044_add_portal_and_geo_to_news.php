<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Política da Quebrada (ADR-057): o portal politica.daquebrada.app.br usa a mesma redação, o mesmo fluxo
 * de revisão e o mesmo editor do portal de notícias. A editoria define o portal; cada matéria ganha a
 * geografia do IBGE (UF e município) e a esfera (municipal, estadual ou nacional) para os filtros.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news_categories', function (Blueprint $t) {
            $t->string('portal', 12)->default('noticias')->after('slug');
            $t->index(['portal', 'is_active', 'sort']);
        });
        Schema::table('news_articles', function (Blueprint $t) {
            $t->string('portal', 12)->default('noticias')->after('slug');
            $t->char('state_uf', 2)->nullable()->after('municipality_id');
            $t->string('geo_scope', 10)->nullable()->after('state_uf');       // municipal | estadual | nacional
            $t->index(['portal', 'status', 'published_at']);
            $t->index(['portal', 'state_uf', 'published_at']);
            $t->index(['portal', 'municipality_id', 'published_at']);
        });
        Schema::table('news_tips', function (Blueprint $t) {
            $t->string('portal', 12)->default('noticias')->after('id');
        });

        // Matérias que já têm município: UF preenchida a partir do cadastro do IBGE
        DB::table('news_articles')->whereNotNull('municipality_id')->orderBy('id')->chunkById(500, function ($rows) {
            $ufs = DB::table('municipalities')->whereIn('id', $rows->pluck('municipality_id'))->pluck('uf', 'id');
            foreach ($rows as $r) {
                DB::table('news_articles')->where('id', $r->id)->update(['state_uf' => $ufs[$r->municipality_id] ?? null, 'geo_scope' => 'municipal']);
            }
        });

        // Editorias iniciais do portal de política (editáveis no painel; nenhuma matéria é criada)
        $rows = [
            ['pol-municipios', 'Câmaras e prefeituras', 'Vereadores, prefeitos, orçamento e votações da sua cidade', '#FFD500'],
            ['pol-estados', 'Estados e DF', 'Assembleias, Câmara Legislativa, governadores e secretarias', '#2563EB'],
            ['pol-congresso', 'Congresso Nacional', 'Câmara dos Deputados, Senado, projetos e votações', '#16A34A'],
            ['pol-governo-federal', 'Governo federal', 'Presidência, ministérios e programas', '#0D9488'],
            ['pol-justica', 'Justiça e controle', 'STF, TSE, tribunais de contas, Ministério Público', '#7C3AED'],
            ['pol-eleicoes', 'Eleições', 'Calendário, candidaturas, regras e resultados oficiais', '#DC2626'],
            ['pol-fiscalize', 'Fiscalize', 'Transparência, gastos públicos, emendas e serviços na quebrada', '#EA580C'],
            ['pol-entrevistas', 'Entrevistas', 'Conversas com quem decide e com quem é afetado', '#DB2777'],
            ['pol-opiniao', 'Opinião', 'Colunas e artigos assinados (a opinião é de quem assina)', '#525252'],
        ];
        foreach ($rows as $i => [$slug, $name, $desc, $color]) {
            if (! DB::table('news_categories')->where('slug', $slug)->exists()) {
                DB::table('news_categories')->insert(['slug' => $slug, 'portal' => 'politica', 'name' => $name, 'description' => $desc, 'color' => $color, 'sort' => $i, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('news_categories')->where('portal', 'politica')->whereNotExists(fn ($q) => $q->from('news_articles')->whereColumn('news_articles.news_category_id', 'news_categories.id'))->delete();
        Schema::table('news_tips', fn (Blueprint $t) => $t->dropColumn('portal'));
        Schema::table('news_articles', function (Blueprint $t) {
            $t->dropIndex(['portal', 'status', 'published_at']);
            $t->dropIndex(['portal', 'state_uf', 'published_at']);
            $t->dropIndex(['portal', 'municipality_id', 'published_at']);
            $t->dropColumn(['portal', 'state_uf', 'geo_scope']);
        });
        Schema::table('news_categories', function (Blueprint $t) {
            $t->dropIndex(['portal', 'is_active', 'sort']);
            $t->dropColumn('portal');
        });
    }
};
