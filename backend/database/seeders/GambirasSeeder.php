<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Categorias do Gambiras da Quebrada. Sem veículos e sem imóveis (têm projetos próprios). */
class GambirasSeeder extends Seeder
{
    public function run(): void
    {
        $cats = [
            ['eletronicos', 'Celulares e eletrônicos', 'Smartphone'], ['informatica', 'Informática', 'Laptop'], ['games', 'Games', 'Gamepad2'],
            ['casa', 'Casa, móveis e decoração', 'Sofa'], ['eletrodomesticos', 'Eletrodomésticos', 'Refrigerator'], ['moda', 'Moda e beleza', 'Shirt'],
            ['infantil', 'Bebês e crianças', 'Baby'], ['esportes', 'Esportes, bike e lazer', 'Bike'], ['musica', 'Música e instrumentos', 'Guitar'],
            ['ferramentas', 'Ferramentas e construção', 'Hammer'], ['livros', 'Livros, escola e papelaria', 'BookOpen'], ['pets', 'Pets: acessórios e adoção', 'PawPrint'],
            ['colecionaveis', 'Antiguidades e colecionáveis', 'Gem'], ['servicos', 'Serviços da quebrada', 'Wrench', true], ['outros', 'Outros', 'Package'],
        ];
        foreach ($cats as $i => $c) {
            DB::table('gambira_categories')->updateOrInsert(['slug' => $c[0]], ['name' => $c[1], 'icon' => $c[2], 'services' => $c[3] ?? false, 'sort' => $i, 'is_active' => true]);
        }
    }
}
