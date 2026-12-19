<?php

namespace Database\Seeders;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Availability;
use App\Domains\Marcenaria\Models\Offering;
use App\Domains\Marcenaria\Models\Portfolio;
use App\Domains\Marcenaria\Models\Specialty;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Vitrines de DEMONSTRAÇÃO (só fora de produção, chamado pelo DemoSeeder). Nomes e dados claramente fictícios,
 * e-mails no domínio .local; nenhuma foto (o portfólio mostra "sem fotos" até alguém enviar).
 */
class MarcenariaDemoSeeder extends Seeder
{
    public function run(): void
    {
        $city = Municipality::where('name', 'Brasília')->first() ?? Municipality::query()->first();
        if (! $city) {
            return;
        }
        $demo = [
            ['Marcenaria Exemplo Ceilândia', 'empresa', 'Ceilândia', ['cozinhas', 'dormitorios', 'closets'], 'Cozinhas e dormitórios sob medida em MDF.', 25, 450000],
            ['Exemplo Móveis Planejados', 'autonomo', 'Taguatinga', ['salas', 'escritorios'], 'Painéis, racks e home office.', 15, 180000],
            ['Projetos Exemplo 3D', 'projetista', 'Samambaia', ['projeto_3d'], 'Projeto 3D, detalhamento e plano de corte.', 7, 60000],
            ['Montagem Exemplo', 'montador', 'Recanto das Emas', ['montagem'], 'Montagem e instalação de móveis planejados.', 3, 25000],
        ];
        foreach ($demo as $i => [$name, $kind, $hood, $specs, $tagline, $days, $from]) {
            $owner = User::updateOrCreate(['email' => "marcenaria{$i}@demo.daquebrada.local"], ['name' => "Demo Marcenaria {$i}", 'status' => 'active']);
            $w = Workshop::updateOrCreate(['slug' => Str::slug($name)], [
                'owner_user_id' => $owner->id, 'kind' => $kind, 'trade_name' => $name, 'tagline' => $tagline, 'about' => "[DEMONSTRAÇÃO] {$tagline} Dados fictícios para testes.",
                'municipality_id' => $city->id, 'neighborhood' => $hood, 'lat' => $city->center_lat, 'lng' => $city->center_lng, 'avg_production_days' => $days,
                'price_from_cents' => $from, 'warranty_policy' => '[DEMONSTRAÇÃO] Garantia de exemplo.', 'status' => 'active', 'plan_slug' => 'gratis', 'accepting_orders' => true,
            ]);
            WorkshopMember::updateOrCreate(['workshop_id' => $w->id, 'user_id' => $owner->id], ['role' => 'owner', 'status' => 'active']);
            $w->specialties()->sync(Specialty::whereIn('slug', $specs)->pluck('id'));
            Offering::updateOrCreate(['workshop_id' => $w->id, 'name' => 'Visita técnica e medição'], ['price_from_cents' => null, 'unit' => 'visita', 'active' => true]);
            Portfolio::updateOrCreate(['workshop_id' => $w->id, 'title' => 'Trabalho de demonstração'], ['category' => $kind === 'montador' ? 'guarda_roupa' : 'cozinha', 'status' => 'published',
                'description' => '[DEMONSTRAÇÃO] Sem fotos reais.']);
            foreach ([1, 2, 3, 4, 5] as $wd) {
                Availability::firstOrCreate(['workshop_id' => $w->id, 'weekday' => $wd, 'start_time' => '09:00'], ['end_time' => '17:00', 'slot_minutes' => 60]);
            }
        }
    }
}
