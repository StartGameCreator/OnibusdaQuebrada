<?php

namespace Tests\Feature;

use App\Domains\Botecos\Engine\Scoring;
use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\Place;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\News\Models\NewsArticle;
use Database\Seeders\BotecosRegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Expansão regional do Botecos (ADR-101): cidades, concurso por município, coordenador e indicadores. */
class BotecosRegionTest extends TestCase
{
    use RefreshDatabase;

    private const P = '/api/v1/botecos';

    private const A = '/api/v1/admin/botecos';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(BotecosRegionSeeder::class);
        Carbon::setTestNow(Carbon::parse('2026-03-02 15:00:00', 'UTC'));
        $this->admin = User::factory()->withRole('boteco_admin')->create();
    }

    private function asUser(User $u): static
    {
        Sanctum::actingAs($u->fresh());

        return $this;
    }

    private function city(string $slug): int
    {
        return Municipality::where('slug', "{$slug}-go")->firstOrFail()->id;
    }

    private function place(string $name, string $city, bool $publish = true, string $hood = 'Centro'): Place
    {
        $id = $this->asUser(User::factory()->create())->postJson(self::P.'/painel', ['name' => $name, 'category_id' => DB::table('bt_categories')->where('slug', 'bares-e-botecos')->value('id'), 'responsible_name' => 'Maria', 'whatsapp' => '61999991234',
            'municipality_id' => $this->city($city), 'neighborhood' => $hood, 'address' => 'Rua 1', 'lat' => -16.2, 'lng' => -47.9, 'hours' => ['mon' => [['10:00', '22:00']]]])->assertCreated()->json('data.id');
        $this->postJson(self::P."/painel/{$id}/enviar")->assertOk();
        $publish && $this->asUser($this->admin)->postJson(self::A."/estabelecimentos/{$id}/decidir", ['decision' => 'approve'])->assertOk();

        return Place::findOrFail($id);
    }

    private function edition(array $more = []): int
    {
        $id = $this->asUser($this->admin)->postJson(self::A.'/edicoes', $more + ['name' => 'Comida de Boteco', 'year' => 2026, 'rules' => 'Regulamento.', 'entries_from' => '2026-03-01', 'entries_until' => '2026-03-10', 'visits_from' => '2026-03-11', 'visits_until' => '2026-03-20',
            'live_ranking' => false, 'min_visits' => 1, 'categories' => [['name' => 'Petisco']]])->assertCreated()->json('data.id');
        $this->postJson(self::A."/edicoes/{$id}/publicar", ['on' => true])->assertOk();

        return $id;
    }

    private function enter(Place $p, int $ed): int
    {
        $id = $this->asUser($p->owner)->postJson(self::P."/painel/{$p->id}/concurso", ['edition_id' => $ed, 'category_id' => Edition::findOrFail($ed)->categories->first()->id, 'dish_name' => "Prato {$p->name}", 'accept_rules' => true])->assertCreated()->json('data.id');
        $this->asUser($this->admin)->postJson(self::A."/inscricoes/{$id}/decidir", ['approve' => true])->assertOk();

        return $id;
    }

    private function coordinator(string ...$cities): User
    {
        $u = User::factory()->create();
        foreach ($cities as $c) {
            $this->asUser($this->admin)->postJson(self::A.'/coordenadores', ['email' => strtoupper($u->email), 'municipality_id' => $this->city($c)])->assertCreated();
        }

        return $u->fresh();
    }

    public function test_four_cities_have_their_own_pages(): void
    {
        $this->assertSame(['luziania', 'cidade-ocidental', 'valparaiso-de-goias', 'novo-gama'], $this->getJson(self::P.'/catalogo')->assertOk()->json('data.cities.*.slug'));
        $this->getJson(self::P.'/inicio')->assertJsonCount(4, 'data.cities')->assertJsonPath('data.cities.0.count', 0);      // sem cadastro também aparece
        $a = $this->place('Bar Um', 'luziania', true, 'Setor Fumal');
        $this->place('Bar Dois', 'luziania');
        $this->place('Bar Gama', 'novo-gama');

        $this->getJson(self::P.'/inicio')->assertJsonPath('data.cities.0.count', 2)->assertJsonPath('data.cities.3.count', 1);
        $this->getJson(self::P.'/cidades/luziania')->assertOk()->assertJsonPath('data.city.uf', 'GO')->assertJsonPath('data.total', 2)->assertJsonCount(2, 'data.recent')->assertJsonCount(1, 'data.categories')
            ->assertJsonPath('data.neighborhoods.1', ['name' => 'Setor Fumal', 'count' => 1])->assertJsonPath('data.contest', null)->assertJsonPath('data.news', []);
        $this->getJson(self::P.'/cidades/mapa')->assertNotFound();
        $this->getJson(self::P.'/estabelecimentos?city=luziania&neighborhood=Setor%20Fumal')->assertJsonPath('meta.total', 1);
        $this->getJson(self::P.'/estabelecimentos?city=novo-gama')->assertJsonPath('data.0.name', 'Bar Gama');
        $this->getJson(self::P.'/mapa?city=novo-gama')->assertJsonCount(1, 'data');
        $this->getJson(self::P."/estabelecimentos/{$a->slug}")->assertJsonPath('data.city_slug', 'luziania');
        $html = $this->get(self::P.'/og/cidade/luziania')->assertOk()->getContent();
        $this->assertStringContainsString('Bar Dois', $html);
        $this->assertStringNotContainsString('Bar Gama', $html);
        $this->assertStringContainsString('/valparaiso-de-goias</loc>', $this->get(self::P.'/sitemap.xml')->getContent());
    }

    public function test_home_gives_every_city_a_turn(): void
    {
        $this->place('Gama 1', 'novo-gama');
        foreach (range(1, 9) as $i) {
            Carbon::setTestNow(now()->addMinute());
            $this->place("Luz {$i}", 'luziania');
        }
        $names = $this->getJson(self::P.'/inicio')->assertJsonCount(8, 'data.recent')->json('data.recent.*.name');
        $this->assertSame(['Luz 9', 'Gama 1', 'Luz 8'], array_slice($names, 0, 3));
    }

    public function test_place_needs_an_attended_city_and_a_neighborhood(): void
    {
        $p = $this->place('Bar Um', 'luziania', false);
        $this->asUser($p->owner)->patchJson(self::P."/painel/{$p->id}", ['municipality_id' => $this->city('formosa')])->assertStatus(422)->assertJsonPath('error', 'city_not_available');
        $this->patchJson(self::P."/painel/{$p->id}", ['neighborhood' => ''])->assertOk();
        $this->asUser($this->admin)->postJson(self::A."/estabelecimentos/{$p->id}/decidir", ['decision' => 'approve'])->assertStatus(422)->assertJsonPath('error', 'not_ready');

        // Cidade nova entra pelo painel, sem mudar código
        $this->postJson(self::A.'/cidades', ['municipality_id' => $this->city('formosa'), 'name' => 'Formosa', 'active' => true])->assertCreated()->assertJsonPath('data.4.slug', 'formosa');
        $this->postJson(self::A.'/cidades', ['municipality_id' => $this->city('formosa'), 'name' => 'Formosa', 'active' => true])->assertStatus(422);
        $this->asUser($p->owner)->patchJson(self::P."/painel/{$p->id}", ['municipality_id' => $this->city('formosa'), 'neighborhood' => 'Centro'])->assertOk();
        $id = DB::table('bt_cities')->where('slug', 'formosa')->value('id');
        $this->asUser($this->admin)->putJson(self::A."/cidades/{$id}", ['name' => 'Formosa', 'intro' => 'Terra do Itiquira', 'active' => false])->assertOk();
        $this->getJson(self::P.'/cidades/formosa')->assertNotFound();
        $this->getJson(self::P.'/inicio')->assertJsonCount(4, 'data.cities');
        $this->asUser(User::factory()->withRole('moderator')->create())->getJson(self::A.'/cidades')->assertForbidden();
    }

    public function test_regional_contest_ranks_and_awards_each_city(): void
    {
        $places = ['A' => $this->place('Bar A', 'luziania'), 'B' => $this->place('Bar B', 'luziania'), 'C' => $this->place('Bar C', 'novo-gama'), 'D' => $this->place('Bar D', 'valparaiso-de-goias')];
        $ed = $this->edition();
        $this->assertCount(4, $this->getJson(self::P.'/concurso')->json('data.0.cities'));                    // sem escolha = as quatro
        foreach ($places as $p) {
            $this->enter($p, $ed);
        }
        // Quem está no concurso não troca de cidade
        $this->asUser($places['A']->owner)->patchJson(self::P."/painel/{$places['A']->id}", ['municipality_id' => $this->city('novo-gama')])->assertStatus(409)->assertJsonPath('error', 'in_contest');
        $row = $this->asUser($this->admin)->getJson(self::A.'/edicoes')->json('data.0');
        $this->putJson(self::A."/edicoes/{$ed}", ['municipality_ids' => [$this->city('luziania')]] + $row)->assertStatus(409)->assertJsonPath('error', 'city_in_use');

        $base = self::A."/edicoes/{$ed}";
        $this->postJson("{$base}/premios", ['title' => 'Melhor da cidade', 'kind' => 'outro', 'per_city' => true])->assertStatus(422);
        $this->postJson("{$base}/premios", ['title' => 'Melhor da cidade', 'kind' => 'outro', 'per_city' => true, 'place_position' => 1])->assertCreated()->assertJsonPath('data.per_city', true);
        $this->postJson("{$base}/premios", ['title' => 'Campeão regional', 'kind' => 'outro', 'place_position' => 1])->assertCreated();
        $this->postJson("{$base}/jurados", ['email' => 'ana@exemplo.test', 'name' => 'Ana'])->assertCreated();
        $j = User::factory()->create(['email' => 'ana@exemplo.test']);
        $this->asUser($j)->postJson(self::P.'/jurado/convites/'.DB::table('bt_jurors')->value('id').'/aceitar')->assertOk();
        $this->asUser($this->admin)->postJson("{$base}/visitas/distribuir", ['per_entry' => 1])->assertJsonPath('data.created', 4);
        Carbon::setTestNow(Carbon::parse('2026-03-12 18:00:00', 'UTC'));
        $visits = collect($this->asUser($j)->getJson(self::P."/jurado/{$ed}")->json('data.visits'))->pluck('id', 'entry.place.name');
        foreach (['Bar A' => 9, 'Bar B' => 8, 'Bar C' => 7, 'Bar D' => 6] as $name => $v) {
            $scores = [];
            foreach (Scoring::CRITERIA as [, $items]) {
                $scores += array_fill_keys(array_keys($items), $v);
            }
            $this->postJson(self::P."/jurado/{$ed}/visitas/{$visits[$name]}/avaliar", ['scores' => $scores, 'visited_at' => '2026-03-12T12:00', 'presence_confirmed' => true])->assertCreated();
        }
        Carbon::setTestNow(Carbon::parse('2026-03-22 12:00:00', 'UTC'));
        $this->asUser($this->admin)->getJson("{$base}/classificacao")->assertJsonPath('data.rows.*.city_position', [1, 2, 1, 1]);
        $this->postJson("{$base}/resultado")->assertOk();
        $rank = collect($this->getJson(self::P.'/concurso/'.Edition::findOrFail($ed)->slug)->json('data.ranking'))->keyBy('place.name');
        $this->assertSame([1, 2, 3, 4], $rank->pluck('position')->all());
        $this->assertSame([1, 2, 1, 1], $rank->pluck('city_position')->all());
        $this->assertEqualsCanonicalizing(['Melhor da cidade', 'Campeão regional'], $rank['Bar A']['awards']);
        $this->assertSame([[], ['Melhor da cidade'], ['Melhor da cidade']], [$rank['Bar B']['awards'], $rank['Bar C']['awards'], $rank['Bar D']['awards']]);
        $this->getJson(self::P.'/cidades/novo-gama')->assertJsonPath('data.contest.ranking.0.place.name', 'Bar C')->assertJsonCount(1, 'data.contest.participants');
        $code = DB::table('bt_awards')->join('bt_entries', 'bt_entries.id', '=', 'bt_awards.entry_id')->where('bt_entries.place_id', $places['C']->id)->value('bt_awards.code');
        $this->getJson(self::P."/certificados/{$code}")->assertJsonPath('data.position_in', 'Novo Gama');
        $this->assertStringContainsString('Novo Gama', $this->get(self::A."/relatorios/classificacao?edition_id={$ed}")->assertOk()->getContent());

        $this->getJson(self::A.'/indicadores')->assertOk()->assertJsonPath('data.cities.0.participants', 2)->assertJsonPath('data.cities.0.visits_done', 2)->assertJsonPath('data.totals.evaluations', 4)->assertJsonPath('data.cities.1.places', 0);
        $this->postJson("{$base}/reabrir", ['reason' => 'conferir de novo'])->assertOk();
        $this->assertSame(0, DB::table('bt_entries')->whereNotNull('final_city_position')->count());
    }

    public function test_edition_for_some_cities_refuses_the_others(): void
    {
        $p = $this->place('Bar Gama', 'novo-gama');
        $ed = $this->edition(['municipality_ids' => [$this->city('luziania'), $this->city('valparaiso-de-goias')]]);
        $this->asUser($p->owner)->getJson(self::P."/painel/{$p->id}/concurso")->assertJsonPath('data.open', []);
        $this->postJson(self::P."/painel/{$p->id}/concurso", ['edition_id' => $ed, 'category_id' => Edition::findOrFail($ed)->categories->first()->id, 'dish_name' => 'X', 'accept_rules' => true])->assertStatus(422)->assertJsonPath('error', 'other_city');
        $this->getJson(self::P.'/cidades/novo-gama')->assertJsonPath('data.contest', null);
    }

    public function test_coordinator_works_only_in_the_own_city(): void
    {
        $mine = $this->place('Bar Meu', 'luziania', false);
        $other = $this->place('Bar Outro', 'novo-gama', false);
        $c = $this->coordinator('luziania');
        $this->asUser($c)->getJson(self::A)->assertOk()->assertJsonPath('data.perms', ['places', 'visits', 'region'])->assertJsonPath('data.cities', ['Luziânia'])->assertJsonPath('data.places.pending', 1);
        $this->getJson('/api/v1/admin/pending')->assertOk()->assertJsonFragment(['boteco_places' => 1]);
        $this->getJson(self::A.'/estabelecimentos')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $mine->id);
        $this->getJson(self::A."/estabelecimentos/{$other->id}")->assertNotFound();
        $this->postJson(self::A."/estabelecimentos/{$other->id}/decidir", ['decision' => 'approve'])->assertNotFound();
        $this->patchJson(self::P."/painel/{$other->id}", ['name' => 'Invadido'])->assertNotFound();
        $this->postJson(self::A."/estabelecimentos/{$mine->id}/decidir", ['decision' => 'approve'])->assertOk();
        $this->patchJson(self::P."/painel/{$mine->id}", ['municipality_id' => $this->city('novo-gama')])->assertNotFound();
        $this->asUser($this->admin)->postJson(self::A."/estabelecimentos/{$other->id}/decidir", ['decision' => 'approve'])->assertOk();

        $ed = $this->edition();
        [$e1, $e2] = [$this->enter($mine, $ed), $this->enter($other, $ed)];
        $j = $this->postJson(self::A."/edicoes/{$ed}/jurados", ['email' => 'ana@exemplo.test', 'name' => 'Ana'])->assertCreated()->json('data.id');
        $this->postJson(self::A."/edicoes/{$ed}/visitas", ['entry_ids' => [$e2], 'juror_ids' => [$j]])->assertJsonPath('data.created', 1);
        $foreign = DB::table('bt_visits')->value('id');

        // Organiza as visitas da cidade, sem e-mail de jurado, notas, regras, inscrição ou resultado
        $this->asUser($c)->getJson(self::A.'/edicoes')->assertOk()->assertJsonPath('meta.perms', ['places', 'visits', 'region']);
        $this->getJson(self::A."/edicoes/{$ed}/inscricoes")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $e1);
        $this->getJson(self::A."/edicoes/{$ed}/jurados")->assertJsonPath('data.0.email', null);
        $this->postJson(self::A."/edicoes/{$ed}/visitas", ['entry_ids' => [$e1, $e2], 'juror_ids' => [$j], 'scheduled_for' => '2026-03-12'])->assertJsonPath('data.created', 1);
        $visit = $this->getJson(self::A."/edicoes/{$ed}/visitas")->assertJsonCount(1, 'data')->json('data.0.id');
        $this->patchJson(self::A."/visitas/{$visit}", ['scheduled_for' => '2026-03-13'])->assertOk();
        $this->deleteJson(self::A."/visitas/{$foreign}")->assertNotFound();
        $this->deleteJson(self::A."/visitas/{$visit}")->assertOk();
        $this->postJson(self::A."/edicoes/{$ed}/visitas/distribuir", ['per_entry' => 1])->assertJsonPath('data.created', 1);
        foreach (['avaliacoes', 'classificacao', 'premios'] as $path) {
            $this->getJson(self::A."/edicoes/{$ed}/{$path}")->assertForbidden();
        }
        $this->postJson(self::A."/inscricoes/{$e1}/decidir", ['approve' => false, 'note' => 'x'])->assertForbidden();
        $this->postJson(self::A.'/edicoes', [])->assertForbidden();
        $this->postJson(self::A.'/coordenadores', ['email' => $c->email, 'municipality_id' => $this->city('novo-gama')])->assertForbidden();

        $this->getJson(self::A.'/indicadores')->assertJsonCount(1, 'data.cities')->assertJsonPath('data.pages', []);
        $csv = $this->get(self::A.'/relatorios/municipios')->assertOk()->getContent();
        $this->assertStringContainsString('Luziânia', $csv);
        $this->assertStringNotContainsString('Novo Gama', $csv);
        $this->getJson(self::A.'/relatorios/estabelecimentos')->assertForbidden();

        // Sai da coordenação e perde o acesso
        $link = $this->asUser($this->admin)->getJson(self::A.'/cidades')->assertOk()->json('data.coordinators.0.id');
        $this->deleteJson(self::A."/coordenadores/{$link}")->assertOk()->assertJsonPath('data', []);
        $this->asUser($c)->getJson(self::A)->assertForbidden();
        $this->asUser($this->admin)->postJson(self::A.'/coordenadores', ['email' => 'ninguem@exemplo.test', 'municipality_id' => $this->city('novo-gama')])->assertStatus(422)->assertJsonPath('error', 'user_not_found');
    }

    public function test_coordinator_cannot_approve_the_own_place(): void
    {
        $p = $this->place('Bar Próprio', 'luziania', false);
        $this->asUser($this->admin)->postJson(self::A.'/coordenadores', ['email' => $p->owner->email, 'municipality_id' => $this->city('luziania')])->assertCreated();
        $this->asUser($p->owner)->postJson(self::A."/estabelecimentos/{$p->id}/decidir", ['decision' => 'approve'])->assertForbidden();
    }

    public function test_local_news_and_events_go_through_review(): void
    {
        $c = $this->coordinator('luziania');
        $cat = DB::table('news_categories')->where('slug', 'gastronomia')->value('id');
        $id = $this->asUser($c)->postJson('/api/v1/admin/news/articles', ['title' => 'O torresmo que virou lenda em Luziânia', 'body' => str_repeat('Texto da reportagem. ', 20), 'news_category_id' => $cat, 'municipality_id' => $this->city('luziania'), 'portal' => 'noticias'])->assertCreated()->json('data.id');
        $this->getJson(self::P.'/cidades/luziania')->assertJsonPath('data.news', []);
        NewsArticle::whereKey($id)->update(['status' => 'published', 'published_at' => now()->subHour()]);
        $this->travel(3)->minutes();                                                                           // passa o cache da página
        $this->getJson(self::P.'/cidades/luziania')->assertJsonPath('data.news.0.title', 'O torresmo que virou lenda em Luziânia');
        $this->getJson(self::P.'/cidades/novo-gama')->assertJsonPath('data.news', []);

        $this->getJson('/api/v1/admin/news/tips')->assertForbidden();                                         // contato de leitor é só da redação
        $this->getJson('/api/v1/admin/pending')->assertJsonMissing(['news_tips' => 0]);
        $event = fn (string $city) => ['title' => 'Festa do Boteco', 'starts_at' => '2026-04-10T18:00', 'venue' => 'Praça', 'municipality_id' => $this->city($city)];
        $this->postJson('/api/v1/eventos/me/eventos', $event('novo-gama'))->assertForbidden();
        $this->postJson('/api/v1/eventos/me/eventos', $event('luziania'))->assertCreated()->assertJsonPath('data.status', 'pending');
        DB::table('ev_events')->update(['status' => 'published']);
        $this->travel(3)->minutes();
        $this->getJson(self::P.'/cidades/luziania')->assertJsonPath('data.events.0.title', 'Festa do Boteco');
    }

    public function test_page_views_are_counted_by_city(): void
    {
        $p = $this->place('Bar Um', 'luziania');
        $ua = ['User-Agent' => 'Mozilla/5.0'];
        $this->postJson(self::P.'/visitas', ['city' => 'luziania'], $ua)->assertOk();
        $this->postJson(self::P.'/visitas', ['city' => 'luziania'], $ua)->assertOk();
        $this->postJson(self::P.'/visitas', ['page' => 'inicio'], $ua)->assertOk();
        $this->postJson(self::P.'/visitas', ['page' => 'inventada'], $ua)->assertStatus(422);
        $this->postJson(self::P.'/visitas', ['page' => 'mapa'], ['User-Agent' => 'Googlebot/2.1'])->assertOk();
        $this->postJson(self::P."/estabelecimentos/{$p->slug}/visita", [], $ua)->assertOk();
        $this->asUser($this->admin)->getJson(self::A.'/indicadores?days=7')->assertJsonPath('data.cities.0.page_views', 1)->assertJsonPath('data.cities.0.views', 2)
            ->assertJsonPath('data.pages.0', ['label' => 'Início', 'views' => 1])->assertJsonPath('data.pages.2.views', 0)->assertJsonPath('data.top.0.name', 'Bar Um');
    }
}
