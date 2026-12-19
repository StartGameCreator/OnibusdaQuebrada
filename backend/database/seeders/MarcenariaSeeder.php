<?php

namespace Database\Seeders;

use App\Domains\Marcenaria\Engine\Hardware;
use App\Domains\Marcenaria\Engine\ParametricEngine;
use App\Domains\Marcenaria\Engine\Rules;
use App\Domains\Marcenaria\Models\FurnitureTemplate;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Models\Specialty;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Marceneiros da Quebrada (ADR-063): especialidades e planos iniciais.
 * Preço de plano pago e percentuais de comissão NÃO vêm daqui: o plano Profissional nasce inativo e o
 * superadministrador define preço e regras em Admin → Marceneiros → Regras comerciais.
 */
class MarcenariaSeeder extends Seeder
{
    public function run(): void
    {
        $specialties = [
            ['cozinhas', 'Cozinhas planejadas', 'chef-hat'], ['dormitorios', 'Dormitórios e guarda-roupas', 'bed-double'], ['closets', 'Closets', 'shirt'],
            ['salas', 'Salas, painéis e racks', 'tv'], ['banheiros', 'Banheiros', 'bath'], ['escritorios', 'Escritórios e home office', 'briefcase'],
            ['comercial', 'Móveis comerciais e lojas', 'store'], ['lavanderia', 'Lavanderias e áreas de serviço', 'washing-machine'],
            ['infantil', 'Quarto infantil', 'baby'], ['madeira_macica', 'Madeira maciça e marcenaria fina', 'tree-pine'],
            ['restauracao', 'Restauração e reforma de móveis', 'wrench'], ['montagem', 'Montagem de móveis', 'hammer'],
            ['projeto_3d', 'Projeto 3D e detalhamento', 'box'], ['corte_cnc', 'Corte, fitagem e usinagem CNC', 'scissors'],
        ];
        foreach ($specialties as $i => [$slug, $name, $icon]) {
            Specialty::updateOrCreate(['slug' => $slug], ['name' => $name, 'icon' => $icon, 'position' => $i]);
        }

        Plan::firstOrCreate(['slug' => 'gratis'], [
            'name' => 'Grátis', 'description' => 'Vitrine, portfólio e pedidos de orçamento.', 'price_cents' => 0, 'interval' => 'month', 'active' => true, 'position' => 0,
            'features' => ['Vitrine pública', 'Portfólio com fotos e vídeos', 'Pedidos de orçamento e conversa', 'Agenda de visitas técnicas'],
            'limits' => ['portfolio_media' => 30, 'members' => 3],
        ]);
        Plan::firstOrCreate(['slug' => 'profissional'], [
            'name' => 'Profissional', 'description' => 'Defina o preço antes de ativar.', 'price_cents' => 0, 'interval' => 'month', 'active' => false, 'position' => 1,
            'features' => ['Portfólio ampliado', 'Equipe maior', 'Créditos de IA no mês'], 'limits' => ['portfolio_media' => 300, 'members' => 25],
        ]);

        // Biblioteca paramétrica central (ADR-064): um registro por modelo do motor
        foreach (ParametricEngine::library() as $t) {
            FurnitureTemplate::updateOrCreate(['workshop_id' => null, 'slug' => $t['engine_key']], [
                'name' => $t['name'], 'category' => $t['category'], 'engine_key' => $t['engine_key'], 'parameters' => $t['parameters'],
                'defaults' => array_map(fn ($p) => $p['default'], $t['parameters']), 'rules_version' => 1, 'is_public' => true, 'active' => true,
            ]);
        }

        // Ferragens genéricas (catálogo central). Sem fabricante nem preço: cada marcenaria cadastra o item real que usa.
        foreach (Hardware::CATALOG as $key => [$name, $category]) {
            $item = HardwareItem::updateOrCreate(['workshop_id' => null, 'sku' => 'GEN-'.strtoupper($key)], [
                'name' => $name.' (genérica)', 'category' => $category, 'engine_key' => $key, 'active' => true,
            ]);
            if ($key === 'dobradica_35' && ! DB::table('mc_hardware_rules')->where('hardware_id', $item->id)->exists()) {
                DB::table('mc_hardware_rules')->insert(['hardware_id' => $item->id, 'rule_type' => 'quantity', 'params' => json_encode(['by_door_height_mm' => Rules::HINGES_BY_HEIGHT]),
                    'source' => 'Regra prática genérica de marcenaria — substituir pela tabela do fabricante', 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        // Chapas e fitas genéricas (sem fabricante e sem preço; formato de chapa a conferir com o fornecedor)
        $generic = [
            ['GEN-MDF18', 'MDF 18 mm (genérico — conferir formato com o fornecedor)', 'mdf', 18, 2750, 1850, 'sheet'],
            ['GEN-MDF15', 'MDF 15 mm (genérico — conferir formato com o fornecedor)', 'mdf', 15, 2750, 1850, 'sheet'],
            ['GEN-HDF6', 'HDF 6 mm para fundo (genérico — conferir formato)', 'hdf', 6, 2750, 1850, 'sheet'],
            ['GEN-FITA045', 'Fita de borda 0,45 mm (genérica)', 'fita', null, null, null, 'm'],
            ['GEN-FITA1', 'Fita de borda 1 mm (genérica)', 'fita', null, null, null, 'm'],
        ];
        foreach ($generic as [$sku, $name, $cat, $th, $l, $w, $unit]) {
            Material::updateOrCreate(['workshop_id' => null, 'sku' => $sku], ['name' => $name, 'category' => $cat, 'thickness_mm' => $th, 'sheet_length_mm' => $l,
                'sheet_width_mm' => $w, 'grain' => 'none', 'sale_unit' => $unit, 'active' => true]);
        }
    }
}
