<?php

use App\Domains\Botecos\Support\BtRegion;
use App\Support\Database\ForeignKeyIndexer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Botecos da Quebrada, expansão regional (ADR-101): cidades atendidas com página própria, bairro ligado à lista oficial,
 * edição do concurso com várias cidades, prêmio por município e visitas às páginas do portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bt_cities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('municipality_id')->unique()->constrained('municipalities')->cascadeOnDelete();
            $t->string('slug', 60)->unique();                        // endereço da página: /luziania
            $t->string('name', 60);                                  // nome curto do botão: "Valparaíso"
            $t->string('intro', 400)->nullable();
            $t->boolean('active')->default(true);                    // desligada: não aceita cadastro e sai do menu
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('bt_edition_cities', function (Blueprint $t) {
            $t->foreignId('edition_id')->constrained('bt_editions')->cascadeOnDelete();
            $t->foreignId('municipality_id')->constrained('municipalities')->restrictOnDelete();
            $t->primary(['edition_id', 'municipality_id']);          // sem linhas = todas as cidades ativas
        });
        Schema::create('bt_page_views', function (Blueprint $t) {
            $t->id();
            $t->string('page', 40);                                  // inicio | busca | mapa | concurso | cidade-{municipality_id}
            $t->date('day');
            $t->unsignedInteger('views')->default(0);
            $t->unique(['page', 'day']);
        });
        Schema::table('bt_places', fn (Blueprint $t) => $t->foreignId('neighborhood_id')->nullable()->constrained('neighborhoods')->nullOnDelete());
        Schema::table('bt_prizes', fn (Blueprint $t) => $t->boolean('per_city')->default(false));
        Schema::table('bt_entries', fn (Blueprint $t) => $t->unsignedSmallInteger('final_city_position')->nullable());

        // bt_editions.municipality_id (000083) deixa de ser lida: a cidade de cada edição passa para a tabela nova
        foreach (DB::table('bt_editions')->whereNotNull('municipality_id')->get(['id', 'municipality_id']) as $e) {
            DB::table('bt_edition_cities')->insert(['edition_id' => $e->id, 'municipality_id' => $e->municipality_id]);
        }
        foreach (DB::table('bt_places')->whereNotNull('municipality_id')->whereNotNull('neighborhood')->get(['id', 'municipality_id', 'neighborhood']) as $p) {
            $n = DB::table('neighborhoods')->where('municipality_id', $p->municipality_id)->get(['id', 'name'])->first(fn ($x) => Str::slug($x->name) === Str::slug($p->neighborhood));
            $n && DB::table('bt_places')->where('id', $p->id)->update(['neighborhood_id' => $n->id]);
        }
        BtRegion::install();

        // Reportagens das cidades saem pela redação do portal de notícias, nesta editoria
        if (! DB::table('news_categories')->where('slug', BtRegion::NEWS_CATEGORY)->exists()) {
            DB::table('news_categories')->insert(['slug' => BtRegion::NEWS_CATEGORY, 'portal' => 'noticias', 'name' => 'Gastronomia', 'description' => 'Bares, restaurantes, receitas e o concurso Comida de Boteco', 'color' => '#B45309',
                'sort' => 8, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }

        ForeignKeyIndexer::run(['bt_edition_cities', 'bt_places']);
    }

    public function down(): void
    {
        DB::table('news_categories')->where('slug', BtRegion::NEWS_CATEGORY)->whereNotExists(fn ($q) => $q->from('news_articles')->whereColumn('news_articles.news_category_id', 'news_categories.id'))->delete();
        Schema::table('bt_entries', fn (Blueprint $t) => $t->dropColumn('final_city_position'));
        Schema::table('bt_prizes', fn (Blueprint $t) => $t->dropColumn('per_city'));
        Schema::table('bt_places', function (Blueprint $t) {
            $t->dropForeign(['neighborhood_id']);
            $t->dropColumn('neighborhood_id');
        });
        foreach (['bt_page_views', 'bt_edition_cities', 'bt_cities'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
