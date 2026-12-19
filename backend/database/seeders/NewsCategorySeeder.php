<?php

namespace Database\Seeders;

use App\Domains\News\Models\NewsCategory;
use Illuminate\Database\Seeder;

/** Editorias iniciais do portal (editáveis no painel). Nenhuma matéria é criada. */
class NewsCategorySeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['quebrada', 'Quebrada', 'O dia a dia dos bairros do DF e Entorno', '#FFD500'],
            ['mobilidade', 'Mobilidade', 'Ônibus, metrô, trânsito e calçadas', '#2563EB'],
            ['cidade', 'Cidade e serviços', 'Saúde, escolas, obras e serviços públicos', '#16A34A'],
            ['seguranca', 'Segurança', 'Segurança pública e direitos', '#DC2626'],
            ['trabalho', 'Trabalho e renda', 'Emprego, cursos e empreendedorismo local', '#EA580C'],
            ['cultura', 'Cultura', 'Música, arte, eventos e rolês', '#DB2777'],
            ['esporte', 'Esporte', 'Várzea, quadras e atletas da quebrada', '#0D9488'],
            ['opiniao', 'Opinião', 'Colunas e artigos assinados', '#7C3AED'],
        ];
        foreach ($rows as $i => [$slug, $name, $desc, $color]) {
            NewsCategory::firstOrCreate(['slug' => $slug], ['name' => $name, 'description' => $desc, 'color' => $color, 'sort' => $i]);
        }
    }
}
