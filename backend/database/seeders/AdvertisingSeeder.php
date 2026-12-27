<?php

namespace Database\Seeders;

use App\Domains\Advertising\Models\AdvertisingPlacement;
use App\Domains\Marketplace\Models\MarketplaceIntegration;
use Illuminate\Database\Seeder;

/**
 * Cria apenas os ESPAÇOS publicitários (estrutura). Planos e preços NÃO são criados aqui:
 * são definidos pelo comercial no painel, como exige o briefing.
 */
class AdvertisingSeeder extends Seeder
{
    public function run(): void
    {
        $placements = [
            'home_banner' => 'Banner da página inicial',
            'schedule_banner' => 'Banner na consulta de horários',
            'sponsored_card' => 'Card patrocinado',
            'line_context' => 'Anúncio contextual por linha',
            'offers' => 'Vitrine de ofertas e cupons',
            'radio' => 'Patrocínio da rádio web',
            'radio_site_banner' => 'Site da rádio: banner principal',
            'radio_site_stores' => 'Site da rádio: vitrine de lojistas locais',
            'news_banner' => 'Portal de notícias: banner',
            'news_feed' => 'Portal de notícias: card patrocinado no feed',
            'marceneiro_banner' => 'Marceneiros: banner patrocinado (busca e projetos prontos)',
            'marceneiro_fornecedores' => 'Marceneiros: fornecedores patrocinados no painel da marcenaria',
            'tv_banner' => 'TV: banner patrocinado (início e páginas dos programas)',
            'delivery_banner' => 'Delivery Food: banner patrocinado (início e busca)',
            'mecanicos_banner' => 'Mecânicos: banner patrocinado (início e busca)',
            'botecos_banner' => 'Botecos: banner patrocinado (início e busca)',
        ];
        foreach ($placements as $key => $name) {
            AdvertisingPlacement::firstOrCreate(['key' => $key], ['name' => $name]);
        }

        MarketplaceIntegration::firstOrCreate([], ['site_url' => 'https://lojasdaquebrada.com.br', 'name' => 'Lojas da Quebrada']);
    }
}
