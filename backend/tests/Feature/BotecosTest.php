<?php

namespace Tests\Feature;

use App\Domains\Botecos\Engine\Scoring;
use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\Evaluation;
use App\Domains\Botecos\Models\Place;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Database\Seeders\BotecosRegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

/** Botecos da Quebrada (ADR-100). Rodar: php artisan test --filter=Botecos */
class BotecosTest extends TestCase
{
    use RefreshDatabase;

    private const P = '/api/v1/botecos';

    private const A = '/api/v1/admin/botecos';

    private User $admin;

    private int $city;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(BotecosRegionSeeder::class);
        Storage::fake('public');
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2026-03-02 15:00:00', 'UTC'));
        $this->admin = User::factory()->withRole('boteco_admin')->create();
        $this->city = Municipality::where('slug', 'luziania-go')->firstOrFail()->id;
    }

    private function asUser(User $u): static
    {
        Sanctum::actingAs($u);

        return $this;
    }

    private function category(string $slug): int
    {
        return (int) DB::table('bt_categories')->where('slug', $slug)->value('id');
    }

    private function photo(int $w = 900, int $h = 700): UploadedFile
    {
        return UploadedFile::fake()->image('foto.jpg', $w, $h);
    }

    private function fields(array $more = []): array
    {
        return $more + ['responsible_name' => 'Maria das Dores', 'legal_name' => 'Maria Bar LTDA', 'email' => 'maria@exemplo.test', 'whatsapp' => '(61) 99999-1234', 'municipality_id' => $this->city, 'neighborhood' => 'Setor Teste',
            'address' => 'QNM 10, loja 2', 'lat' => -15.82, 'lng' => -48.11, 'hours' => ['mon' => [['10:00', '02:00']]], 'payments' => ['pix', 'dinheiro'], 'about' => 'Feijoada no sábado.'];
    }

    /** Cadastra, envia e (se pedido) aprova. */
    private function place(string $name, bool $publish = true, array $more = [], ?User $owner = null): Place
    {
        $owner ??= User::factory()->create();
        $id = $this->asUser($owner)->postJson(self::P.'/painel', ['name' => $name, 'category_id' => $this->category('bares-e-botecos')] + $this->fields($more))->assertCreated()->json('data.id');
        $this->postJson(self::P."/painel/{$id}/enviar")->assertOk()->assertJsonPath('data.status', 'pending');
        if ($publish) {
            $this->asUser($this->admin)->postJson(self::A."/estabelecimentos/{$id}/decidir", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'published');
        }

        return Place::findOrFail($id);
    }

    private function edition(array $more = []): int
    {
        $d = $more + ['name' => 'Comida de Boteco da Quebrada', 'year' => 2026, 'rules' => 'Regulamento da edição.', 'municipality_ids' => [$this->city], 'entries_from' => '2026-03-01', 'entries_until' => '2026-03-10', 'visits_from' => '2026-03-11', 'visits_until' => '2026-03-20',
            'live_ranking' => false, 'min_visits' => 1, 'categories' => [['name' => 'Petisco'], ['name' => 'Prato feito']]];
        $id = $this->asUser($this->admin)->postJson(self::A.'/edicoes', $d)->assertCreated()->json('data.id');
        $this->postJson(self::A."/edicoes/{$id}/publicar", ['on' => true])->assertOk()->assertJsonPath('data.phase', 'entries');

        return $id;
    }

    private function enter(Place $p, int $edition, string $dish): int
    {
        $cat = Edition::findOrFail($edition)->categories->first()->id;
        $id = $this->asUser($p->owner)->postJson(self::P."/painel/{$p->id}/concurso", ['edition_id' => $edition, 'category_id' => $cat, 'dish_name' => $dish, 'accept_rules' => true])->assertCreated()->json('data.id');
        $this->asUser($this->admin)->postJson(self::A."/inscricoes/{$id}/decidir", ['approve' => true])->assertOk();

        return $id;
    }

    private function juror(int $edition, string $email): User
    {
        $this->asUser($this->admin)->postJson(self::A."/edicoes/{$edition}/jurados", ['email' => $email, 'name' => ucfirst(strtok($email, '@'))])->assertCreated();
        $u = User::factory()->create(['email' => $email]);
        $invite = $this->asUser($u)->getJson(self::P.'/jurado')->assertOk()->json('data.invites.0.id');
        $this->postJson(self::P."/jurado/convites/{$invite}/aceitar")->assertOk();

        return $u;
    }

    private function scores(float $v, array $more = []): array
    {
        $out = [];
        foreach (Scoring::CRITERIA as [, $items]) {
            $out += array_fill_keys(array_keys($items), $v);
        }

        return $more + $out;
    }

    private function sheet(float $v, array $more = []): array
    {
        return $more + ['scores' => $this->scores($v), 'visited_at' => '2026-03-12T12:00', 'presence_confirmed' => true, 'comment' => 'segredo do jurado', 'lat' => -15.82, 'lng' => -48.11];
    }

    public function test_place_goes_from_registration_to_the_public_page(): void
    {
        $owner = User::factory()->create();
        $this->asUser($owner);
        $id = $this->postJson(self::P.'/painel', ['name' => 'Bar da Maria', 'category_id' => $this->category('bares-e-botecos')])->assertCreated()->json('data.id');
        $this->postJson(self::P."/painel/{$id}/enviar")->assertStatus(422)->assertJsonPath('error', 'not_ready');
        $this->patchJson(self::P."/painel/{$id}", $this->fields())->assertOk()->assertJsonPath('data.missing', []);
        $this->post(self::P."/painel/{$id}/imagem/capa", ['photo' => $this->photo()], ['Accept' => 'application/json'])->assertOk();
        $this->post(self::P."/painel/{$id}/fotos", ['photo' => $this->photo(), 'kind' => 'dish', 'caption' => 'Torresmo'], ['Accept' => 'application/json'])->assertCreated();
        $item = $this->postJson(self::P."/painel/{$id}/cardapio", ['name' => 'Moela à moda', 'section' => 'Petiscos', 'price_cents' => 2500])->assertCreated()->json('data.id');
        $this->post(self::P."/painel/{$id}/cardapio/{$item}/foto", ['photo' => $this->photo()], ['Accept' => 'application/json'])->assertOk();
        $this->getJson(self::P.'/estabelecimentos/bar-da-maria')->assertNotFound();
        $this->postJson(self::P."/painel/{$id}/enviar")->assertOk();
        $this->postJson(self::P."/painel/{$id}/enviar")->assertStatus(409);

        // Dono não aprova o próprio cadastro; recusa exige motivo
        $this->postJson(self::A."/estabelecimentos/{$id}/decidir", ['decision' => 'approve'])->assertForbidden();
        $this->asUser($this->admin)->postJson(self::A."/estabelecimentos/{$id}/decidir", ['decision' => 'reject'])->assertStatus(422);
        $this->postJson(self::A."/estabelecimentos/{$id}/decidir", ['decision' => 'approve'])->assertOk();

        $pub = $this->getJson(self::P.'/estabelecimentos/bar-da-maria')->assertOk()->assertJsonPath('data.menu.0.name', 'Moela à moda')->assertJsonPath('data.has_whatsapp', true)->assertJsonPath('data.open.open', true);
        foreach (['99999', 'Maria das Dores', 'LTDA', 'maria@exemplo'] as $private) {
            $this->assertStringNotContainsString($private, $pub->getContent());
        }
        $this->assertStringNotContainsString('Dores', (string) DB::table('bt_places')->where('id', $id)->value('responsible_name'));    // criptografado
        $this->getJson(self::P.'/estabelecimentos?q=MOELA')->assertOk()->assertJsonPath('meta.total', 1);                                 // busca por prato, sem diferenciar maiúsculas
        $this->getJson(self::P.'/estabelecimentos?category=pizzarias')->assertJsonPath('meta.total', 0);
        $this->getJson(self::P.'/estabelecimentos?lat=-15.83&lng=-48.11')->assertJsonPath('data.0.km', 1.1);
        $this->getJson(self::P.'/estabelecimentos?lat=-10&lng=-48.11')->assertJsonPath('meta.total', 0);
        $this->getJson(self::P.'/estabelecimentos?open_now=1')->assertJsonPath('meta.total', 1);
        $this->getJson(self::P.'/mapa')->assertJsonPath('data.0.slug', 'bar-da-maria');
        $this->getJson(self::P.'/inicio')->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.dishes.0.name', 'Moela à moda');
        $this->getJson(self::P.'/inicio')->assertJsonPath('data.recent.0.slug', 'bar-da-maria');    // vindo do cache

        // Pausar tira do ar
        $this->asUser($owner)->postJson(self::P."/painel/{$id}/pausar", ['on' => true])->assertOk();
        $this->getJson(self::P.'/estabelecimentos/bar-da-maria')->assertNotFound();
    }

    public function test_clicks_are_counted_and_go_through_the_server(): void
    {
        $p = $this->place('Bar do Zé');
        $ua = ['User-Agent' => 'Mozilla/5.0 (Android)'];
        $this->postJson(self::P."/estabelecimentos/{$p->slug}/visita", [], $ua)->assertOk();
        $this->postJson(self::P."/estabelecimentos/{$p->slug}/visita", [], $ua)->assertOk();     // mesma pessoa em 30 min
        $to = $this->get(self::P."/estabelecimentos/{$p->slug}/ir/whatsapp", $ua)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/5561999991234?text=', $to);
        $to = $this->get(self::P."/estabelecimentos/{$p->slug}/ir/rota", $ua)->assertRedirect()->headers->get('Location');
        $this->assertStringContainsString('google.com/maps/dir/?api=1&destination=-15.82', $to);
        $this->get(self::P."/estabelecimentos/{$p->slug}/ir/whatsapp", ['User-Agent' => 'Googlebot/2.1'])->assertRedirect();
        $this->asUser($p->owner)->getJson(self::P."/painel/{$p->id}/numeros?days=7")->assertOk()->assertJsonPath('data.totals', ['views' => 1, 'whatsapp' => 1, 'maps' => 1, 'social' => 0]);
    }

    public function test_panel_is_isolated_and_inputs_are_checked(): void
    {
        $p = $this->place('Bar A');
        $item = $this->asUser($p->owner)->postJson(self::P."/painel/{$p->id}/cardapio", ['name' => 'Caldo'])->json('data.id');
        $this->patchJson(self::P."/painel/{$p->id}", ['google_url' => 'https://site-falso.test/maps'])->assertStatus(422)->assertJsonPath('error', 'invalid_google_url');
        $this->patchJson(self::P."/painel/{$p->id}", ['facebook' => 'https://facebook.com.falso.test/x'])->assertStatus(422);
        $this->patchJson(self::P."/painel/{$p->id}", ['whatsapp' => '123'])->assertStatus(422);
        $this->patchJson(self::P."/painel/{$p->id}", ['name' => '<b>Bar</b> A', 'instagram' => 'https://instagram.com/bar.a/'])->assertOk()->assertJsonPath('data.name', 'Bar A')->assertJsonPath('data.instagram', 'bar.a');

        $other = User::factory()->create();
        $this->asUser($other);
        $mine = $this->postJson(self::P.'/painel', ['name' => 'Bar B', 'category_id' => $this->category('pizzarias')])->json('data.id');
        foreach (['', '/numeros', '/concurso'] as $path) {
            $this->getJson(self::P."/painel/{$p->id}{$path}")->assertNotFound();
        }
        $this->patchJson(self::P."/painel/{$p->id}", ['name' => 'Invadido'])->assertNotFound();
        $this->deleteJson(self::P."/painel/{$mine}/cardapio/{$item}")->assertNotFound();
        $this->putJson(self::P."/painel/{$mine}/cardapio/{$item}", ['name' => 'X'])->assertNotFound();
        $this->getJson(self::P."/jurado/{$this->edition()}")->assertForbidden();
    }

    public function test_permissions_by_profile(): void
    {
        $p = $this->place('Bar A', false);
        $this->asUser(User::factory()->withRole('moderator')->create());
        $this->getJson(self::A)->assertOk()->assertJsonPath('data.perms', ['places']);
        $this->getJson(self::A.'/estabelecimentos')->assertOk();
        $this->postJson(self::A.'/categorias', ['name' => 'X', 'icon' => 'beer'])->assertForbidden();
        $this->getJson(self::A.'/edicoes')->assertForbidden();
        $this->asUser(User::factory()->withRole('commercial_manager')->create());
        $this->postJson(self::A.'/patrocinadores', ['name' => 'Cervejaria X', 'tier' => 'ouro', 'url' => 'https://exemplo.test'])->assertCreated();
        $this->postJson(self::A."/estabelecimentos/{$p->id}/decidir", ['decision' => 'approve'])->assertForbidden();
        $this->getJson(self::A.'/relatorios/estabelecimentos')->assertOk();
        $this->getJson(self::A.'/relatorios/avaliacoes?edition_id=1')->assertForbidden();
        $this->asUser(User::factory()->create())->getJson(self::A)->assertForbidden();
        $this->asUser(User::factory()->withRole('super_admin')->create())->getJson(self::A)->assertOk()->assertJsonCount(8, 'data.perms');
    }

    public function test_team_manages_catalog_plans_and_highlights(): void
    {
        $p = $this->place('Bar A');
        $this->asUser($this->admin);
        $id = $this->postJson(self::A.'/categorias', ['name' => 'Food trucks', 'icon' => 'store'])->assertCreated()->assertJsonPath('data.slug', 'food-trucks')->json('data.id');
        $this->putJson(self::A."/categorias/{$id}", ['name' => 'Food trucks', 'icon' => 'store', 'active' => false])->assertOk();
        $this->assertNotContains('food-trucks', array_column($this->getJson(self::P.'/catalogo')->json('data.categories'), 'slug'));
        // O bairro conferido na aprovação entra na lista; corrigir a grafia corrige os cadastros
        $n = $p->neighborhood_id;
        $this->assertDatabaseHas('neighborhoods', ['id' => $n, 'municipality_id' => $this->city, 'name' => 'Setor Teste']);
        $this->putJson(self::A."/bairros/{$n}", ['municipality_id' => $this->city, 'name' => 'SETOR TESTE'])->assertOk();
        $this->assertSame('SETOR TESTE', $p->refresh()->neighborhood);
        $this->postJson(self::A.'/bairros', ['municipality_id' => $this->city, 'name' => 'Setor teste'])->assertStatus(422);
        $this->postJson(self::A.'/planos', ['name' => 'Destaque', 'active' => true])->assertStatus(422);     // sem preço não aparece
        $plan = $this->postJson(self::A.'/planos', ['name' => 'Destaque', 'active' => true, 'price_cents' => 1000, 'highlight' => true])->assertCreated()->json('data.id');
        $this->postJson(self::A."/estabelecimentos/{$p->id}/plano", ['plan_id' => $plan, 'featured_until' => '2026-04-01'])->assertOk();
        $this->getJson(self::P.'/inicio')->assertJsonPath('data.featured.0.featured', 'Patrocinado');
        $photo = $this->asUser($p->owner)->post(self::P."/painel/{$p->id}/fotos", ['photo' => $this->photo(), 'kind' => 'facade'], ['Accept' => 'application/json'])->json('data.photos.0.id');
        $this->asUser($this->admin)->postJson(self::A."/fotos/{$photo}/ocultar", ['on' => true])->assertOk();
        $this->getJson(self::P."/estabelecimentos/{$p->slug}")->assertJsonPath('data.photos', []);
        $this->getJson(self::A.'/bairros?municipality_id='.$this->city)->assertOk()->assertJsonPath('data.loose', []);
        $this->assertDatabaseHas('audit_logs', ['action' => 'botecos.place_plan']);
    }

    public function test_contest_from_entry_to_prizes(): void
    {
        [$a, $b] = [$this->place('Bar A'), $this->place('Bar B')];
        $ed = $this->edition();
        $slug = Edition::findOrFail($ed)->slug;
        $this->enter($a, $ed, 'Torresmo');
        $this->enter($b, $ed, 'Moela');
        $c1 = Edition::findOrFail($ed)->categories->first()->id;
        $this->asUser($a->owner)->postJson(self::P."/painel/{$a->id}/concurso", ['edition_id' => $ed, 'category_id' => $c1, 'dish_name' => 'Outro', 'accept_rules' => true])->assertStatus(409);
        $j1 = $this->juror($ed, 'ana@exemplo.test');
        $j2 = $this->juror($ed, 'beto@exemplo.test');

        $this->asUser($this->admin);
        $this->postJson(self::A."/edicoes/{$ed}/premios", ['title' => 'Campeão', 'kind' => 'trafego', 'place_position' => 1, 'featured_days' => 30])->assertCreated();
        $free = $this->postJson(self::A."/edicoes/{$ed}/premios", ['title' => 'Reportagem', 'kind' => 'reportagem'])->assertCreated()->json('data.id');
        $this->postJson(self::A."/edicoes/{$ed}/visitas/distribuir", ['per_entry' => 2])->assertCreated()->assertJsonPath('data.created', 4);
        $this->postJson(self::A."/edicoes/{$ed}/visitas/distribuir", ['per_entry' => 2])->assertJsonPath('data.created', 0);

        $visits = fn (User $u) => collect($this->asUser($u)->getJson(self::P."/jurado/{$ed}")->assertOk()->json('data.visits'))->pluck('id', 'entry.place.name');
        [$v1, $v2] = [$visits($j1), $visits($j2)];
        $url = fn (int $v) => self::P."/jurado/{$ed}/visitas/{$v}/avaliar";
        $this->asUser($j1)->postJson($url($v1['Bar A']), $this->sheet(9, ['visited_at' => '2026-03-02T11:00']))->assertStatus(422)->assertJsonPath('error', 'visits_closed');

        Carbon::setTestNow(Carbon::parse('2026-03-12 18:00:00', 'UTC'));
        $this->postJson($url($v1['Bar A']), $this->sheet(9, ['presence_confirmed' => false]))->assertStatus(422);
        $this->postJson($url($v1['Bar A']), $this->sheet(9, ['visited_at' => '2026-03-13T12:00']))->assertStatus(422)->assertJsonPath('error', 'future_visit');
        $this->postJson($url($v1['Bar A']), $this->sheet(9, ['scores' => $this->scores(9, ['limpeza' => 11])]))->assertStatus(422);
        $this->postJson($url($v2['Bar A']), $this->sheet(9))->assertNotFound();                                             // visita de outro jurado
        $this->post($url($v1['Bar A']), $this->sheet(9, ['presence_confirmed' => '1', 'photos' => [$this->photo()]]), ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.score', 900);
        $this->postJson($url($v1['Bar A']), $this->sheet(10))->assertStatus(409)->assertJsonPath('error', 'already_evaluated');
        $this->postJson($url($v1['Bar B']), $this->sheet(8))->assertCreated();
        $this->asUser($j2)->postJson($url($v2['Bar A']), $this->sheet(8))->assertCreated();
        $this->postJson($url($v2['Bar B']), $this->sheet(8.5))->assertCreated();

        // Público: sem classificação parcial, nota individual, comentário ou nome de jurado
        $pub = $this->getJson(self::P."/concurso/{$slug}")->assertOk()->assertJsonPath('data.ranking', [])->assertJsonCount(2, 'data.entries');
        foreach (['segredo do jurado', 'Ana', 'ana@exemplo'] as $x) {
            $this->assertStringNotContainsString($x, $pub->getContent());
        }
        // Lojista também não vê nada antes do resultado
        $mine = $this->asUser($a->owner)->getJson(self::P."/painel/{$a->id}/concurso")->assertOk()->assertJsonPath('data.entries.0.score', null);
        $this->assertStringNotContainsString('segredo', $mine->getContent());

        $this->asUser($this->admin);
        $sheets = $this->getJson(self::A."/edicoes/{$ed}/avaliacoes")->assertOk()->assertJsonCount(4, 'data')->assertJsonPath('meta.broken', [])->assertJsonPath('data.3.distance_m', 0)->json('data');
        $this->get($sheets[3]['photos'][0])->assertOk();                                                                    // link assinado
        $this->get(strtok($sheets[3]['photos'][0], '?'))->assertForbidden();
        $this->getJson(self::A."/edicoes/{$ed}/classificacao")->assertJsonPath('data.rows.0.place.name', 'Bar A')->assertJsonPath('data.rows.0.score', 850)->assertJsonPath('data.rows.1.score', 825);
        $this->postJson(self::A."/edicoes/{$ed}/resultado")->assertStatus(422)->assertJsonPath('error', 'not_counting');
        $this->postJson(self::A."/avaliacoes/{$sheets[3]['id']}/anular", ['reason' => 'Visita no dia errado'])->assertOk();
        $this->getJson(self::A."/edicoes/{$ed}/classificacao")->assertJsonPath('data.rows.0.place.name', 'Bar B')->assertJsonPath('data.broken', []);
        $this->asUser($j1)->postJson($url($v1['Bar A']), $this->sheet(9))->assertCreated();                                  // refaz a ficha anulada

        Carbon::setTestNow(Carbon::parse('2026-03-22 12:00:00', 'UTC'));
        $this->asUser($this->admin)->postJson(self::A."/edicoes/{$ed}/resultado")->assertOk()->assertJsonPath('data.phase', 'finished');
        $res = $this->getJson(self::P."/concurso/{$slug}")->assertJsonPath('data.ranking.0.place.name', 'Bar A')->assertJsonPath('data.ranking.0.score', 850)->assertJsonPath('data.ranking.0.awards', ['Campeão']);
        $this->assertStringNotContainsString('criteria":{', $res->getContent());
        $page = $this->getJson(self::P."/estabelecimentos/{$a->slug}")->assertJsonPath('data.featured', 'Destaque premiado')->assertJsonPath('data.contest.0.position', 1);
        $code = $page->json('data.contest.0.awards.0.code');
        $this->getJson(self::P."/certificados/{$code}")->assertOk()->assertJsonPath('data.title', 'Campeão');
        $this->get(self::P."/selo/{$code}.svg")->assertOk()->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');
        $this->getJson(self::P.'/certificados/CB-ZZZZZZZZ')->assertNotFound();
        $entryB = DB::table('bt_entries')->where('place_id', $b->id)->value('id');
        $award = $this->postJson(self::A."/edicoes/{$ed}/premios/{$free}/conceder", ['entry_id' => $entryB])->assertCreated()->json('data.id');
        $this->postJson(self::A."/vencedores/{$award}/entrega", ['on' => true, 'note' => 'Entregue em mãos'])->assertOk();
        $this->postJson(self::A."/edicoes/{$ed}/reabrir", ['reason' => 'corrigir algo'])->assertStatus(409);
        foreach (['inscricoes', 'avaliacoes', 'classificacao', 'premios'] as $type) {
            $csv = $this->get(self::A."/relatorios/{$type}?edition_id={$ed}")->assertOk();
            $this->assertStringContainsString('Bar B', $csv->getContent(), $type);
        }
        $this->asUser($a->owner)->getJson(self::P."/painel/{$a->id}/concurso")->assertJsonPath('data.entries.0.position', 1)->assertJsonPath('data.entries.0.awards.0.title', 'Campeão');
    }

    public function test_tampering_with_a_sheet_is_detected_and_blocks_the_result(): void
    {
        $a = $this->place('Bar A');
        $ed = $this->edition(['live_ranking' => true]);
        $this->enter($a, $ed, 'Torresmo');
        $j = $this->juror($ed, 'ana@exemplo.test');
        $this->asUser($this->admin)->postJson(self::A."/edicoes/{$ed}/visitas/distribuir", ['per_entry' => 1])->assertCreated();
        Carbon::setTestNow(Carbon::parse('2026-03-12 18:00:00', 'UTC'));
        $v = $this->asUser($j)->getJson(self::P."/jurado/{$ed}")->json('data.visits.0.id');
        $this->postJson(self::P."/jurado/{$ed}/visitas/{$v}/avaliar", $this->sheet(7))->assertCreated();
        $this->getJson(self::P.'/concurso/'.Edition::findOrFail($ed)->slug)->assertJsonPath('data.partial', true)->assertJsonPath('data.ranking.0.score', 700);   // esta edição mostra a parcial

        $ev = Evaluation::firstOrFail();
        foreach ([fn () => $ev->update(['score' => 1000]), fn () => $ev->delete()] as $try) {
            try {
                $try();
                $this->fail('A ficha não pode mudar pelo sistema.');
            } catch (LogicException) {
            }
        }
        DB::table('bt_evaluations')->where('id', $ev->id)->update(['score' => 1000]);     // direto no banco
        Carbon::setTestNow(Carbon::parse('2026-03-22 12:00:00', 'UTC'));
        $this->asUser($this->admin)->getJson(self::A."/edicoes/{$ed}/avaliacoes")->assertJsonPath('meta.broken', [$ev->id]);
        $this->postJson(self::A."/edicoes/{$ed}/resultado")->assertStatus(409)->assertJsonPath('error', 'integrity');
    }

    public function test_juror_cannot_judge_the_own_place(): void
    {
        $owner = User::factory()->create(['email' => 'dona@exemplo.test']);
        $a = $this->place('Bar da Dona', true, [], $owner);
        $ed = $this->edition();
        $entry = $this->enter($a, $ed, 'Torresmo');
        $jid = $this->postJson(self::A."/edicoes/{$ed}/jurados", ['email' => 'dona@exemplo.test', 'name' => 'Dona'])->assertCreated()->json('data.id');
        $this->postJson(self::A."/edicoes/{$ed}/visitas", ['entry_ids' => [$entry], 'juror_ids' => [$jid]])->assertStatus(422)->assertJsonPath('error', 'conflict');
        $this->postJson(self::A."/edicoes/{$ed}/visitas/distribuir", ['per_entry' => 1])->assertJsonPath('data.created', 0);
    }

    public function test_seo_pages_and_sitemap(): void
    {
        $p = $this->place('Bar "do" <Zé>');
        $this->getJson(self::P.'/estabelecimentos')->assertOk();
        $html = $this->get(self::P."/og/estabelecimento/{$p->slug}")->assertOk()->getContent();
        $this->assertStringContainsString('application/ld+json', $html);
        $this->assertStringContainsString('BarOrPub', $html);
        $this->assertStringNotContainsString('<Zé>', $html);
        $this->assertStringNotContainsString('http-equiv="refresh"', $html);
        $ed = $this->edition();
        Cache::forget('bt:sitemap');
        $this->get(self::P.'/og/concurso/'.Edition::findOrFail($ed)->slug)->assertOk();
        $xml = $this->get(self::P.'/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString("/estabelecimento/{$p->slug}</loc>", $xml);
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_admin_edits_lists_sponsors_and_plans(): void
    {
        $p = $this->place('Bar do Cadastro');
        $json = ['Accept' => 'application/json'];
        $this->getJson(self::A."/estabelecimentos/{$p->id}")->assertOk()->assertJsonPath('data.name', 'Bar do Cadastro');
        $this->getJson(self::A.'/categorias')->assertOk()->assertJsonCount(12, 'data');

        // Corrigir o bairro na lista corrige também os cadastros
        $n = $p->neighborhood_id;
        $this->putJson(self::A."/bairros/{$n}", ['municipality_id' => $this->city, 'name' => 'Setor Novo'])->assertOk();
        $this->assertSame('Setor Novo', $p->refresh()->neighborhood);
        $this->getJson(self::P.'/bairros?municipality_id='.$this->city)->assertOk()->assertJsonFragment(['Setor Novo']);
        $this->deleteJson(self::A."/bairros/{$n}")->assertStatus(409);       // há estabelecimento nele
        $empty = $this->postJson(self::A.'/bairros', ['municipality_id' => $this->city, 'name' => 'Setor Vazio'])->assertCreated()->json('data.id');
        $this->deleteJson(self::A."/bairros/{$empty}")->assertOk();

        $s = $this->postJson(self::A.'/patrocinadores', ['name' => 'Patrocinador', 'tier' => 'ouro', 'notes' => 'condição interna'])->assertCreated()->json('data.id');
        $this->putJson(self::A."/patrocinadores/{$s}", ['name' => 'Patrocinador Novo', 'tier' => 'master'])->assertOk()->assertJsonPath('data.tier', 'master');
        $this->post(self::A."/patrocinadores/{$s}/logo", ['photo' => $this->photo(300, 200)], $json)->assertOk();
        $this->getJson(self::A.'/patrocinadores')->assertOk()->assertJsonPath('data.0.name', 'Patrocinador Novo');
        $this->assertStringNotContainsString('condição interna', (string) $this->getJson(self::P.'/inicio')->assertOk()->getContent());

        $plan = $this->getJson(self::A.'/planos')->assertOk()->json('data.0.id');
        $this->putJson(self::A."/planos/{$plan}", ['name' => 'Gratuito', 'active' => true])->assertStatus(422);
        $this->putJson(self::A."/planos/{$plan}", ['name' => 'Básico', 'price_cents' => 0, 'active' => true])->assertOk()->assertJsonPath('data.name', 'Básico');

        // Moderador cuida dos cadastros, não das listas nem do dinheiro
        $this->asUser(User::factory()->withRole('moderator')->create());
        $this->getJson(self::A."/estabelecimentos/{$p->id}")->assertOk();
        $this->getJson(self::A.'/categorias')->assertForbidden();
        $this->getJson(self::A.'/planos')->assertForbidden();
    }

    public function test_admin_organizes_edition_jurors_visits_and_prizes(): void
    {
        $json = ['Accept' => 'application/json'];
        $a = $this->place('Bar Um');
        $b = $this->place('Bar Dois');
        $e = $this->edition();
        $entry = $this->enter($a, $e, 'Torresmo');
        $other = $this->enter($b, $e, 'Caldo');
        $this->getJson(self::P.'/concurso')->assertOk()->assertJsonPath('data.0.id', $e);
        $this->asUser($this->admin)->post(self::A."/edicoes/{$e}/capa", ['photo' => $this->photo(1600, 900)], $json)->assertOk();
        $this->getJson(self::A."/edicoes/{$e}/inscricoes")->assertOk()->assertJsonCount(2, 'data');

        $row = $this->getJson(self::A.'/edicoes')->assertOk()->json('data.0');
        $keep = ['name' => 'Edição Renomeada', 'live_ranking' => true, 'categories' => $row['categories']];
        $this->putJson(self::A."/edicoes/{$e}", $keep + collect($row)->only(['year', 'rules', 'municipality_ids', 'entries_from', 'entries_until', 'visits_from', 'visits_until', 'min_visits'])->all())
            ->assertOk()->assertJsonPath('data.name', 'Edição Renomeada');

        $this->juror($e, 'ana@exemplo.test');
        $this->juror($e, 'bia@exemplo.test');
        $jurors = $this->asUser($this->admin)->getJson(self::A."/edicoes/{$e}/jurados")->assertOk()->assertJsonCount(2, 'data')->json('data.*.id');
        $this->postJson(self::A."/edicoes/{$e}/visitas", ['entry_ids' => [$entry, $other], 'juror_ids' => $jurors])->assertCreated()->assertJsonPath('data.created', 4);
        $visits = $this->getJson(self::A."/edicoes/{$e}/visitas")->assertOk()->assertJsonCount(4, 'data')->json('data');
        $this->patchJson(self::A."/visitas/{$visits[0]['id']}", ['scheduled_for' => '2026-03-13'])->assertOk()->assertJsonPath('data.scheduled_for', '2026-03-13');
        $this->deleteJson(self::A."/visitas/{$visits[0]['id']}")->assertOk();
        $this->deleteJson(self::A."/edicoes/{$e}/jurados/{$jurors[1]}")->assertOk();
        $this->getJson(self::A."/edicoes/{$e}/jurados")->assertOk()->assertJsonCount(1, 'data');

        $prize = $this->postJson(self::A."/edicoes/{$e}/premios", ['title' => 'Troféu', 'kind' => 'outro', 'place_position' => 1])->assertCreated()->json('data.id');
        $this->putJson(self::A."/edicoes/{$e}/premios/{$prize}", ['title' => 'Troféu de ouro', 'kind' => 'outro', 'place_position' => 1])->assertOk()->assertJsonPath('data.title', 'Troféu de ouro');
        $this->getJson(self::A."/edicoes/{$e}/premios")->assertOk()->assertJsonCount(1, 'data.prizes');
        $this->deleteJson(self::A."/edicoes/{$e}/premios/{$prize}")->assertOk();
        $this->getJson(self::A."/edicoes/{$e}/premios")->assertOk()->assertJsonCount(0, 'data.prizes');
    }

    public function test_owner_lists_places_removes_photo_and_leaves_the_contest(): void
    {
        $json = ['Accept' => 'application/json'];
        $p = $this->place('Bar do Dono');
        $e = $this->edition();
        $cat = Edition::findOrFail($e)->categories->first()->id;
        $this->asUser($p->owner)->getJson(self::P.'/painel')->assertOk()->assertJsonPath('data.places.0.id', $p->id)->assertJsonPath('data.juror', false);
        $this->post(self::P."/painel/{$p->id}/fotos", ['photo' => $this->photo(), 'kind' => 'dish'], $json)->assertCreated();
        $photo = $p->photos()->firstOrFail();
        $entry = $this->postJson(self::P."/painel/{$p->id}/concurso", ['edition_id' => $e, 'category_id' => $cat, 'dish_name' => 'Pastel', 'accept_rules' => true])->assertCreated()->json('data.id');
        $this->post(self::P."/painel/{$p->id}/concurso/{$entry}/foto", ['photo' => $this->photo()], $json)->assertOk();

        // Outra pessoa não mexe no que não é dela
        $this->asUser(User::factory()->create());
        $this->deleteJson(self::P."/painel/{$p->id}/fotos/{$photo->id}")->assertNotFound();
        $this->postJson(self::P."/painel/{$p->id}/concurso/{$entry}/desistir")->assertNotFound();

        $this->asUser($p->owner)->deleteJson(self::P."/painel/{$p->id}/fotos/{$photo->id}")->assertOk();
        $this->assertDatabaseMissing('bt_place_photos', ['id' => $photo->id]);
        $this->postJson(self::P."/painel/{$p->id}/concurso/{$entry}/desistir")->assertOk();
        $this->assertDatabaseHas('bt_entries', ['id' => $entry, 'status' => 'withdrawn']);
    }
}
