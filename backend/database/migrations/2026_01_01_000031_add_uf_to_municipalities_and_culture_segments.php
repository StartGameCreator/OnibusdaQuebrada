<?php

use App\Domains\Culture\Support\CultureCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1) Coluna `uf` em municipalities (cópia da sigla do estado). Os portais de Imóveis, Gambiras,
 *    Carangos e Cultura já liam `municipalities.uf`, que não existia: aqui ela passa a existir e
 *    é mantida pelo próprio model (Municipality::saving).
 * 2) Cultura: segmento cultural no padrão de dados da PNAB/MinC (lista fixa) + outras atuações,
 *    para o filtro em cascata segmento › atuação › estado › cidade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('municipalities', function (Blueprint $table) {
            $table->char('uf', 2)->nullable()->after('state_id')->index();
        });
        foreach (DB::table('states')->get(['id', 'uf']) as $s) {
            DB::table('municipalities')->where('state_id', $s->id)->update(['uf' => $s->uf]);
        }

        Schema::table('culture_profiles', function (Blueprint $table) {
            $table->string('kind', 20)->change();
            $table->string('segment', 20)->nullable()->after('kind');          // segmento principal (padrão PNAB/MinC)
            $table->json('segments')->nullable()->after('segment');            // até 4, o primeiro é o principal
            $table->json('occupations')->nullable()->after('segments');        // outras atuações além da principal
            $table->index(['status', 'segment']);
        });
        // Perfis já existentes: segmento a partir da atuação principal
        $map = CultureCatalog::KIND_SEGMENT;
        foreach (DB::table('culture_profiles')->get(['id', 'kind']) as $p) {
            $seg = $map[$p->kind] ?? 'outros';
            DB::table('culture_profiles')->where('id', $p->id)->update(['segment' => $seg, 'segments' => json_encode([$seg])]);
        }
        Schema::table('culture_projects', function (Blueprint $table) {
            $table->string('area', 20)->change();
        });
    }

    public function down(): void
    {
        Schema::table('culture_profiles', function (Blueprint $table) {
            $table->dropIndex(['status', 'segment']);
            $table->dropColumn(['segment', 'segments', 'occupations']);
        });
        Schema::table('municipalities', function (Blueprint $table) {
            $table->dropIndex(['uf']);
            $table->dropColumn('uf');
        });
    }
};
