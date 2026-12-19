<?php

namespace Database\Seeders;

use App\Domains\Pros\Models\ProCategory;
use App\Domains\Pros\Models\ProPlan;
use App\Domains\Pros\Support\ProCatalog;
use Illuminate\Database\Seeder;

/**
 * Profissionais da Quebrada: árvore inicial de áreas e serviços (editável no painel) e o plano
 * padrão gratuito. Não cria planos pagos nem preços: a equipe cadastra no painel quando quiser cobrar.
 */
class ProsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (ProCatalog::TREE as $i => [$slug, $name, $icon, $qtype, $children]) {
            $area = ProCategory::updateOrCreate(['slug' => $slug], ['name' => $name, 'icon' => $icon, 'parent_id' => null, 'sort' => $i, 'questions' => ProCatalog::QUESTIONS[$qtype] ?? []]);
            foreach ($children as $j => $c) {
                ProCategory::updateOrCreate(['slug' => $c[0]], ['name' => $c[1], 'parent_id' => $area->id, 'council' => $c[2] ?? null, 'sort' => $j]);
            }
        }
        ProPlan::firstOrCreate(['slug' => 'gratis'], [
            'name' => 'Grátis', 'price_cents' => 0, 'period_days' => 30, 'monthly_quotes' => null, 'credits_included' => 0, 'max_services' => 10, 'max_portfolio' => 20,
            'is_default' => true, 'is_active' => true, 'description' => 'Perfil, propostas, serviços com preço, agenda e portfólio.',
        ]);
    }
}
