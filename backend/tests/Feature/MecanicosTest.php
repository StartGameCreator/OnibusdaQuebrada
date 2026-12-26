<?php

namespace Tests\Feature;

use App\Domains\Administration\Models\AuditLog;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\Category;
use App\Domains\Mecanica\Models\Member;
use App\Domains\Mecanica\Models\Notification;
use App\Domains\Mecanica\Models\Photo;
use App\Domains\Mecanica\Models\Resource;
use App\Domains\Mecanica\Models\Review;
use App\Domains\Mecanica\Models\Service;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Services\BookingService;
use App\Domains\Mecanica\Services\GoogleAgenda;
use App\Domains\Mecanica\Services\MechanicPrivacy;
use App\Domains\Mecanica\Support\MeCatalog;
use Database\Seeders\MecanicosRegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Mecânicos da Quebrada (ADR-102): cadastro, aprovação, busca, contatos, avaliações, agenda, Google e permissões. */
class MecanicosTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private const PANEL = '/api/v1/mecanicos/painel';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(MecanicosRegionSeeder::class);
        Http::preventStrayRequests();
        // Segunda-feira, 8h em Brasília
        Carbon::setTestNow(Carbon::parse('2027-01-04 08:00', 'America/Sao_Paulo')->utc());
        $this->owner = User::factory()->create(['name' => 'Rita Lima Souza', 'email' => 'rita@oficina.test']);
        config(['onibus.mecanicos_frontend_url' => 'https://mecanicos.test', 'services.google.client_id' => 'cid', 'services.google.client_secret' => 'sec', 'services.google_maps.server_key' => '', 'services.google_maps.browser_key' => '']);
    }

    private function city(string $slug = 'luziania-go'): Municipality
    {
        return Municipality::where('slug', $slug)->firstOrFail();
    }

    private function fields(array $x = []): array
    {
        return $x + ['responsible_name' => 'Rita Lima', 'document' => '529.982.247-25', 'whatsapp' => '(61) 99999-1234', 'phone' => '61 3333-4444', 'about' => 'Mecânica de bairro com freios e suspensão.', 'address' => 'Rua 1', 'address_number' => '10',
            'neighborhood' => 'Centro', 'zip' => '72800-000', 'municipality_id' => $this->city()->id, 'lat' => -16.25, 'lng' => -47.95, 'email' => 'contato@oficina.test',
            'hours' => ['mon' => [['08:00', '18:00']], 'tue' => [['08:00', '18:00']], 'wed' => [['08:00', '18:00']]], 'category_ids' => Category::whereIn('slug', ['freios', 'suspensao'])->pluck('id')->all()];
    }

    private function workshop(array $x = [], ?User $owner = null, string $name = 'Oficina da Rita'): Workshop
    {
        Sanctum::actingAs($owner ?? $this->owner);
        $id = $this->postJson(self::PANEL, ['name' => $name] + $this->fields($x))->assertCreated()->json('data.id');
        Workshop::whereKey($id)->update(['status' => 'approved', 'approved_at' => now()]);
        Cache::flush();

        return Workshop::findOrFail($id);
    }

    private function guest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    /** Oficina com um elevador e um serviço de 2 h agendável. */
    private function bookableShop(array $rules = [], array $needs = []): array
    {
        $w = $this->workshop();
        $s = Service::create(['workshop_id' => $w->id, 'name' => 'Troca de pastilhas', 'bookable' => true, 'duration_min' => 120, 'needs' => $needs, 'category_id' => Category::where('slug', 'freios')->value('id')]);
        $this->putJson(self::PANEL."/{$w->id}/agenda/regras", ['enabled' => true, 'rules' => $rules + ['step_min' => 60, 'min_notice_hours' => 0, 'lunch' => ['12:00', '13:00']]])->assertOk();

        return [$w->refresh(), $s];
    }

    private function order(Service $s, array $x = []): array
    {
        return $x + ['request_key' => (string) Str::uuid(), 'service_id' => $s->id, 'date' => '2027-01-05', 'time' => '09:00', 'name' => 'João Pedro Alves', 'phone' => '(61) 98888-7777', 'whatsapp' => '61988887777', 'email' => 'joao@cliente.test',
            'vehicle_make' => 'Fiat', 'vehicle_model' => 'Uno', 'vehicle_year' => 2012, 'vehicle_plate' => 'ABC-1D23', 'problem' => 'Barulho ao frear', 'consent' => true];
    }

    // ------------------------------------------------------------------ cadastro e permissões

    public function test_draft_submit_and_approval(): void
    {
        Sanctum::actingAs($this->owner);
        $r = $this->postJson(self::PANEL, ['name' => 'Auto Center Zé & Filhos'])->assertCreated()->assertJsonPath('data.status', 'draft');
        $id = $r->json('data.id');
        $this->assertContains('CPF ou CNPJ', $r->json('data.missing'));
        $this->postJson(self::PANEL."/{$id}/enviar")->assertStatus(422)->assertJsonPath('error', 'not_ready');
        $this->patchJson(self::PANEL."/{$id}", ['document' => '111.111.111-11'])->assertStatus(422)->assertJsonPath('error', 'invalid_document');
        $this->patchJson(self::PANEL."/{$id}", $this->fields())->assertOk()->assertJsonPath('data.missing', [])->assertJsonPath('data.slug', 'auto-center-ze-filhos-luziania-go')->assertJsonPath('data.timezone', 'America/Sao_Paulo');
        // Nada de dado pessoal aberto no banco
        $this->assertStringNotContainsString('52998224725', (string) DB::table('me_workshops')->value('document'));
        $this->postJson(self::PANEL."/{$id}/enviar")->assertOk()->assertJsonPath('data.status', 'pending');
        $this->getJson('/api/v1/mecanicos/oficinas/auto-center-ze-filhos-luziania-go')->assertNotFound();

        $this->postJson("/api/v1/admin/mecanicos/oficinas/{$id}/decidir", ['decision' => 'approve'])->assertForbidden();
        Sanctum::actingAs(User::factory()->withRole('mechanic_admin')->create());
        $this->getJson("/api/v1/admin/mecanicos/oficinas/{$id}")->assertOk()->assertJsonPath('data.document', '52998224725')->assertJsonPath('data.lookalikes', []);
        $this->postJson("/api/v1/admin/mecanicos/oficinas/{$id}/decidir", ['decision' => 'review'])->assertOk()->assertJsonPath('data.status_label', 'Em análise');
        $this->postJson("/api/v1/admin/mecanicos/oficinas/{$id}/decidir", ['decision' => 'reject'])->assertStatus(422)->assertJsonPath('error', 'reason_required');
        $this->postJson("/api/v1/admin/mecanicos/oficinas/{$id}/decidir", ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->guest();
        $pub = $this->getJson('/api/v1/mecanicos/oficinas/auto-center-ze-filhos-luziania-go')->assertOk();
        $body = $pub->getContent();
        foreach (['52998224725', '61999991234', 'contato@oficina.test', 'Rita Lima'] as $private) {
            $this->assertStringNotContainsString($private, $body);
        }
        // Depois de aprovada, trocar o nome não muda o endereço da página
        Sanctum::actingAs($this->owner);
        $this->patchJson(self::PANEL."/{$id}", ['name' => 'Zé Freios'])->assertOk()->assertJsonPath('data.slug', 'auto-center-ze-filhos-luziania-go');
        $this->assertTrue(AuditLog::where('action', 'mecanicos.workshop_approve')->exists());
    }

    public function test_document_accepts_alphanumeric_cnpj(): void
    {
        $this->assertSame('12ABC34501DE35', MeCatalog::document('12.ABC.345/01DE-35'));   // exemplo oficial da Receita
        $this->assertNull(MeCatalog::document('12.ABC.345/01DE-36'));
        $this->assertSame('11222333000181', MeCatalog::document('11.222.333/0001-81'));
    }

    public function test_duplicate_workshop_is_refused(): void
    {
        $this->workshop();
        Sanctum::actingAs(User::factory()->create());
        $this->postJson(self::PANEL, ['name' => 'Outra'] + $this->fields())->assertStatus(409)->assertJsonPath('error', 'duplicate_workshop');
        $this->assertSame(1, Workshop::count());
        $this->postJson(self::PANEL, ['name' => 'Filial'] + $this->fields(['address_number' => '900']))->assertCreated();
    }

    public function test_only_authorized_people_manage_a_workshop(): void
    {
        $w = $this->workshop();
        $stranger = User::factory()->create(['email' => 'outro@x.test']);
        Sanctum::actingAs($stranger);
        foreach (['', '/agendamentos', '/numeros', '/equipe', '/google', '/avaliacoes'] as $p) {
            $this->getJson(self::PANEL."/{$w->id}{$p}")->assertNotFound();
        }
        $this->patchJson(self::PANEL."/{$w->id}", ['name' => 'Tomada'])->assertNotFound();

        Sanctum::actingAs($this->owner);
        $this->postJson(self::PANEL."/{$w->id}/equipe", ['email' => 'Outro@x.test', 'role' => 'attendant'])->assertCreated();
        $invite = Member::where('status', 'invited')->firstOrFail();
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/v1/mecanicos/convites/{$invite->id}", ['accept' => true])->assertNotFound();     // convite é de outro e-mail
        Sanctum::actingAs($stranger);
        $this->getJson(self::PANEL)->assertOk()->assertJsonPath('data.invites.0.role', 'Atendente');
        $this->postJson("/api/v1/mecanicos/convites/{$invite->id}", ['accept' => true])->assertOk()->assertJsonPath('data.workshops.0.id', $w->id);
        $this->getJson(self::PANEL."/{$w->id}/agendamentos")->assertOk();
        $this->getJson(self::PANEL."/{$w->id}")->assertOk()->assertJsonMissingPath('data.document');
        $this->patchJson(self::PANEL."/{$w->id}", ['name' => 'X1'])->assertForbidden();
        $this->getJson(self::PANEL."/{$w->id}/google")->assertForbidden();
        Sanctum::actingAs($this->owner);
        $this->deleteJson(self::PANEL."/{$w->id}/equipe/".Member::where('role', 'owner')->value('id'))->assertStatus(422);
        $this->deleteJson(self::PANEL."/{$w->id}/equipe/{$invite->id}")->assertOk()->assertJsonCount(1, 'data');
        // A equipe do ecossistema edita conteúdo, mas não mexe na conta Google nem na equipe da oficina
        Sanctum::actingAs(User::factory()->withRole('super_admin')->create());
        $this->patchJson(self::PANEL."/{$w->id}", ['about' => 'Texto revisto pela equipe'])->assertOk();
        $this->postJson(self::PANEL."/{$w->id}/google/conectar", ['purpose' => 'calendar'])->assertForbidden();
        $this->getJson(self::PANEL."/{$w->id}/agendamentos")->assertForbidden();
    }

    public function test_pause_and_delete(): void
    {
        $w = $this->workshop();
        $this->postJson(self::PANEL."/{$w->id}/pausar", ['on' => true])->assertOk();
        $this->getJson("/api/v1/mecanicos/oficinas/{$w->slug}")->assertNotFound();
        $this->deleteJson(self::PANEL."/{$w->id}")->assertOk();
        $this->assertSoftDeleted('me_workshops', ['id' => $w->id]);
        $this->getJson(self::PANEL."/{$w->id}")->assertNotFound();
    }

    // ------------------------------------------------------------------ busca, mapa e contatos

    public function test_search_filters_and_map(): void
    {
        $a = $this->workshop();
        $b = $this->workshop(['municipality_id' => $this->city('valparaiso-de-goias-go')->id, 'neighborhood' => 'Jardim', 'zip' => '72870-000', 'lat' => -16.07, 'lng' => -47.98, 'category_ids' => [Category::where('slug', 'pintura')->value('id')]], User::factory()->create(), 'Pintura Boa');
        $b->update(['rating_avg' => 480, 'rating_count' => 3, 'google_state' => 'verified', 'google_place_id' => 'ChIJabcdefghij']);
        Service::create(['workshop_id' => $a->id, 'name' => 'Troca de óleo sintético', 'active' => true]);
        $this->guest();
        $names = fn (string $q) => collect($this->getJson("/api/v1/mecanicos/oficinas?{$q}")->assertOk()->json('data'))->pluck('name')->all();
        $this->assertSame(['Oficina da Rita'], $names('q=óleo'));
        $this->assertSame(['Oficina da Rita'], $names('cidade=luziania-go'));
        $this->assertSame(['Pintura Boa'], $names('categoria=pintura'));
        $this->assertSame(['Pintura Boa'], $names('nota=4.5'));
        $this->assertSame(['Pintura Boa'], $names('verificadas=1'));
        $this->assertSame(['Pintura Boa'], $names('bairro=Jardim'));
        $this->assertSame(['Oficina da Rita'], $names('cep=72800-123'));
        $this->assertCount(2, $names('cep=72899-999'));                // sem oficina no setor: vale a região do CEP
        $this->assertSame(['Pintura Boa', 'Oficina da Rita'], $names('ordem=nota'));
        $this->assertCount(2, $names('ordem=popular'));
        $this->assertSame(['Oficina da Rita', 'Pintura Boa'], $names('lat=-16.25&lng=-47.95&raio=50'));
        $this->assertSame(['Oficina da Rita'], $names('lat=-16.25&lng=-47.95&raio=5'));
        $this->assertEqualsWithDelta(20.3, $this->getJson('/api/v1/mecanicos/oficinas?lat=-16.25&lng=-47.95&raio=50')->json('data.1.km'), 0.3);
        $this->assertCount(2, $names('abertas=1'));
        $this->getJson('/api/v1/mecanicos/mapa')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/mecanicos/inicio')->assertOk()->assertJsonPath('data.total', 2)->assertJsonPath('data.best.0.name', 'Pintura Boa');
        $this->getJson('/api/v1/mecanicos/cidades/luziania-go')->assertOk()->assertJsonPath('data.count', 1)->assertJsonPath('data.neighborhoods.0.name', 'Centro');
        $this->getJson('/api/v1/mecanicos/cidades/nao-existe-xx')->assertNotFound();
        $this->getJson('/api/v1/mecanicos/bairros?municipality_id='.$this->city()->id)->assertOk();
        $this->getJson('/api/v1/mecanicos/catalogo')->assertOk()->assertJsonCount(23, 'data.categories')->assertJsonPath('data.google.ratings', false);
    }

    public function test_contacts_redirect_and_count(): void
    {
        $w = $this->workshop(['website' => 'www.oficinadarita.com.br']);
        $this->guest();
        $h = ['User-Agent' => 'Mozilla/5.0 Teste'];
        $to = $this->get("/api/v1/mecanicos/oficinas/{$w->slug}/ir/whatsapp", $h)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://wa.me/5561999991234?text=', $to);
        $this->assertStringContainsString(rawurlencode('Encontrei sua oficina pelo Marketplace Mecânicos Da Quebrada'), $to);
        $this->get("/api/v1/mecanicos/oficinas/{$w->slug}/ir/whatsapp", $h);
        $this->assertStringContainsString('destination=-16.25%2C-47.95', $this->get("/api/v1/mecanicos/oficinas/{$w->slug}/ir/rota", $h)->headers->get('Location'));
        $this->get("/api/v1/mecanicos/oficinas/{$w->slug}/ir/site", $h)->assertRedirect('https://www.oficinadarita.com.br');
        $this->postJson("/api/v1/mecanicos/oficinas/{$w->slug}/toque", ['what' => 'views'], $h)->assertOk();
        $this->postJson("/api/v1/mecanicos/oficinas/{$w->slug}/toque", ['what' => 'views'], ['User-Agent' => 'Googlebot'])->assertOk();
        $m = DB::table('me_metrics')->first();
        $this->assertSame([1, 1, 1, 1], [(int) $m->whatsapp, (int) $m->maps, (int) $m->site, (int) $m->views]);
        Sanctum::actingAs($this->owner);
        foreach (['week', 'month', 'year'] as $p) {
            $this->getJson(self::PANEL."/{$w->id}/numeros?period={$p}")->assertOk()->assertJsonPath('data.totals.whatsapp', 1);
        }
        $this->patchJson(self::PANEL."/{$w->id}", ['website' => 'javascript:alert(1)'])->assertStatus(422);
        $this->patchJson(self::PANEL."/{$w->id}", ['facebook' => 'https://evil.test/x'])->assertStatus(422);
    }

    // ------------------------------------------------------------------ conteúdo

    public function test_photos_videos_and_services(): void
    {
        Storage::fake('public');
        $w = $this->workshop();
        $u = self::PANEL."/{$w->id}";
        foreach (['facade', 'before_after'] as $k) {
            $this->postJson("{$u}/fotos", ['photo' => UploadedFile::fake()->image('a.jpg', 1200, 900), 'kind' => $k, 'caption' => 'Foto <b>nossa</b>'])->assertCreated();
        }
        [$p1, $p2] = Photo::orderBy('id')->get()->all();
        $this->assertTrue($p1->is_main);
        $this->assertSame('Foto nossa', $p1->caption);
        Storage::disk('public')->assertExists("{$p1->path}-1080.webp");
        $this->patchJson("{$u}/fotos/{$p2->id}", ['is_main' => true, 'caption' => 'Depois'])->assertOk()->assertJsonPath('data.photos.0.id', $p2->id);
        $this->putJson("{$u}/ordem/photos", ['ids' => [$p2->id, $p1->id, 9999]])->assertOk();
        $this->postJson("{$u}/fotos/{$p1->id}/trocar", ['photo' => UploadedFile::fake()->image('b.jpg', 1200, 900)])->assertOk();
        Storage::disk('public')->assertMissing("{$p1->path}-1080.webp");
        $this->postJson("{$u}/fotos", ['photo' => UploadedFile::fake()->create('x.php', 10, 'application/x-php'), 'kind' => 'facade'])->assertStatus(422);
        $this->deleteJson("{$u}/fotos/{$p2->id}")->assertOk()->assertJsonPath('data.photos.0.is_main', true);
        $this->postJson("{$u}/logo", ['photo' => UploadedFile::fake()->image('l.png', 400, 400)])->assertOk();

        $v = ['title' => 'Conheça a oficina', 'kind' => 'intro'];
        $r = $this->postJson("{$u}/videos", ['url' => 'https://youtu.be/dQw4w9WgXcQ'] + $v)->assertCreated();
        $this->assertStringStartsWith('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $r->json('data.videos.0.embed_url'));
        $this->postJson("{$u}/videos", ['url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ'] + $v)->assertStatus(409);
        foreach (['<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe>', 'https://vimeo.com/123456789', 'https://evil.test/watch?v=dQw4w9WgXcQ', 'javascript:alert(1)'] as $bad) {
            $this->postJson("{$u}/videos", ['url' => $bad] + $v)->assertStatus(422);
        }
        $vid = $r->json('data.videos.0.id');
        $this->putJson("{$u}/videos/{$vid}", ['title' => 'Novo título', 'kind' => 'demo', 'is_main' => true])->assertOk()->assertJsonPath('data.videos.0.is_main', true);

        $s = $this->postJson("{$u}/servicos", ['name' => 'Alinhamento', 'price_from_cents' => 9000, 'needs' => ['lift' => 1, 'invalido' => 2]])->assertCreated();
        $this->assertSame(['lift' => 1], $s->json('data.services.0.needs'));
        $sid = $s->json('data.services.0.id');
        $this->postJson("{$u}/servicos/{$sid}/foto", ['photo' => UploadedFile::fake()->image('s.jpg', 900, 700)])->assertOk();
        $this->getJson("/api/v1/mecanicos/oficinas/{$w->slug}")->assertOk()->assertJsonPath('data.services.0.needs_assessment', true)->assertJsonCount(1, 'data.videos');

        // Outra oficina não alcança o conteúdo desta
        $other = $this->workshop(['address_number' => '77'], User::factory()->create(), 'Outra');
        $this->deleteJson(self::PANEL."/{$other->id}/fotos/{$p1->id}")->assertNotFound();
        $this->putJson(self::PANEL."/{$other->id}/servicos/{$sid}", ['name' => 'Roubado'])->assertNotFound();
        $this->deleteJson(self::PANEL."/{$other->id}/videos/{$vid}")->assertNotFound();
        Sanctum::actingAs($this->owner);
        $this->deleteJson("{$u}/videos/{$vid}")->assertOk();
        $this->deleteJson("{$u}/servicos/{$sid}")->assertOk()->assertJsonCount(0, 'data.services');
    }

    // ------------------------------------------------------------------ avaliações

    public function test_reviews_reply_report_and_moderation(): void
    {
        [$w, $s] = $this->bookableShop();
        $url = "/api/v1/mecanicos/oficinas/{$w->slug}";
        $score = ['service' => 5, 'quality' => 4, 'deadline' => 4, 'organization' => 5, 'value' => 3];
        $this->putJson("{$url}/minha-avaliacao", $score)->assertForbidden();                    // dono não se avalia
        $client = User::factory()->create(['name' => 'Carlos Alberto Nunes']);
        Sanctum::actingAs($client);
        $this->putJson("{$url}/minha-avaliacao", ['comment' => 'Chama no 61 98888-7777'] + $score)->assertStatus(422);
        $this->putJson("{$url}/minha-avaliacao", ['value' => 6] + $score)->assertStatus(422);
        $this->putJson("{$url}/minha-avaliacao", ['comment' => 'Muito bom'] + $score)->assertCreated()->assertJsonPath('data.score', 4.2)->assertJsonPath('data.verified_service', false)->assertJsonPath('data.author', 'Carlos N.');
        // Editar não cria outra; com serviço concluído, ganha o selo
        Booking::create(['code' => 'MQ-TESTE001', 'token_hash' => str_repeat('a', 64), 'request_key' => 'k', 'workshop_id' => $w->id, 'service_id' => $s->id, 'service_name' => 'X', 'customer_user_id' => $client->id, 'starts_at' => now()->subDay(), 'ends_at' => now()->subDay()->addHour(), 'status' => 'done', 'done_at' => now()]);
        $this->getJson('/api/v1/mecanicos/minha-conta')->assertOk()->assertJsonCount(1, 'data.bookings')->assertJsonCount(1, 'data.reviews')->assertJsonCount(0, 'data.to_review');
        $this->putJson("{$url}/minha-avaliacao", ['comment' => 'Muito bom mesmo', 'value' => 5] + $score)->assertOk()->assertJsonPath('data.verified_service', true);
        $this->assertSame([1, 460], [Review::count(), $w->refresh()->rating_avg]);
        $id = Review::value('id');

        Sanctum::actingAs($this->owner);
        $this->putJson(self::PANEL."/{$w->id}/avaliacoes/{$id}/resposta", ['reply' => 'Obrigada!'])->assertOk()->assertJsonPath('data.0.reply', 'Obrigada!');
        $this->postJson("{$url}/denuncias", ['target' => 'review', 'id' => $id, 'reason' => 'fake'])->assertCreated();
        foreach (range(1, 3) as $i) {
            $this->assertSame('visible', Review::value('status'));
            Sanctum::actingAs(User::factory()->create());
            $this->postJson("{$url}/denuncias", ['target' => 'review', 'id' => $id, 'reason' => 'offense'])->assertCreated();
        }
        $this->assertSame('hidden', Review::value('status'));
        $this->assertSame([null, 0], [$w->refresh()->rating_avg, $w->rating_count]);

        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        $rep = $this->getJson('/api/v1/admin/mecanicos/denuncias')->assertOk()->assertJsonPath('data.0.snapshot', 'Muito bom mesmo')->json('data.0.id');
        $this->postJson("/api/v1/admin/mecanicos/denuncias/{$rep}", ['accept' => false])->assertOk();
        $this->getJson('/api/v1/admin/mecanicos/denuncias')->assertJsonCount(0, 'data');
        $this->guest();
        $this->getJson("{$url}/avaliacoes")->assertOk()->assertJsonPath('data.0.comment', 'Muito bom mesmo')->assertJsonPath('meta.average', 4.6)->assertJsonPath('meta.criteria.quality', 4);
        Sanctum::actingAs($client);
        $this->deleteJson("{$url}/minha-avaliacao")->assertOk();
        $this->assertNull($w->refresh()->rating_avg);
    }

    // ------------------------------------------------------------------ agendamento

    public function test_booking_flow_by_guest(): void
    {
        config(['mail.default' => 'log']);
        [$w, $s] = $this->bookableShop();
        $this->guest();
        $url = "/api/v1/mecanicos/oficinas/{$w->slug}";
        $days = $this->getJson("{$url}/horarios?service_id={$s->id}&from=2027-01-04&days=5")->assertOk()->json('data');
        $this->assertSame(['08:00', '09:00', '10:00', '13:00', '14:00', '15:00', '16:00'], $days['2027-01-05']);     // 2 h não atravessam o almoço
        $this->assertSame([], $days['2027-01-07']);                                                                    // quinta fechada
        $this->postJson("{$url}/agendamentos", ['consent' => false] + $this->order($s))->assertStatus(422);
        $this->postJson("{$url}/agendamentos", ['site' => 'http://spam'] + $this->order($s))->assertStatus(422);
        $this->postJson("{$url}/agendamentos", ['time' => '09:07'] + $this->order($s))->assertStatus(409);

        $order = $this->order($s);
        $token = $this->postJson("{$url}/agendamentos", $order)->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.token');
        $this->postJson("{$url}/agendamentos", $order)->assertOk()->assertJsonPath('data.token', $token);              // toque duplo
        $this->assertSame(1, Booking::count());
        $this->postJson("{$url}/agendamentos", $this->order($s, ['time' => '10:00', 'phone' => '61977776666']))->assertStatus(409)->assertJsonPath('error', 'slot_taken');
        $raw = (array) DB::table('me_bookings')->first();
        foreach (['customer_name', 'customer_phone', 'customer_email', 'vehicle_plate', 'problem'] as $c) {
            $this->assertGreaterThan(100, strlen($raw[$c]), $c);                                                         // criptografado
        }
        $this->assertStringNotContainsString($token, json_encode($raw));
        // E-mail não configurado: registrado como indisponível, nunca como enviado
        $this->assertSame(['unavailable'], Notification::where('channel', '!=', 'internal')->distinct()->pluck('status')->all());
        $this->assertSame(1, Notification::where('user_id', $this->owner->id)->where('channel', 'internal')->count());

        Sanctum::actingAs($this->owner);
        $id = Booking::value('id');
        $p = self::PANEL."/{$w->id}/agendamentos";
        $this->getJson("{$p}?from=2027-01-04&to=2027-01-10")->assertOk()->assertJsonPath('data.0.customer', 'João Pedro Alves')->assertJsonPath('meta.counts.pending', 1);
        $this->getJson("{$p}/{$id}")->assertOk()->assertJsonPath('data.plate', 'ABC1D23')->assertJsonPath('data.problem', 'Barulho ao frear');
        $this->postJson("{$p}/{$id}/refuse")->assertStatus(422);
        $this->postJson("{$p}/{$id}/no_show")->assertStatus(409);
        $this->postJson("{$p}/{$id}/confirm")->assertOk()->assertJsonPath('data.status', 'confirmed')->assertJsonPath('data.sync_status', 'none');
        $this->postJson("{$p}/{$id}/confirm")->assertStatus(409);

        $this->guest();
        $t = "/api/v1/mecanicos/agendamentos/{$token}";
        $this->getJson($t)->assertOk()->assertJsonPath('data.status_label', 'Confirmado')->assertJsonPath('data.can_change', true)->assertJsonMissingPath('data.phone');
        $this->getJson('/api/v1/mecanicos/agendamentos/'.str_repeat('0', 64))->assertNotFound();
        $this->assertContains('10:00', $this->getJson("{$t}/horarios?from=2027-01-05&days=1")->assertOk()->json('data')['2027-01-05']);     // o próprio horário não atrapalha
        $this->postJson("{$t}/remarcar", ['date' => '2027-01-06', 'time' => '13:00'])->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.date', '2027-01-06');
        $this->deleteJson("{$t}/dados")->assertStatus(409);
        $this->postJson("{$t}/cancelar", ['reason' => 'Vendi o carro'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->postJson("{$t}/cancelar")->assertStatus(409);
        $this->deleteJson("{$t}/dados")->assertOk()->assertJsonPath('data.anonymized', true);
        $this->assertNull(Booking::first()->customer_name);
        $this->getJson("{$url}/horarios?service_id={$s->id}&from=2027-01-05&days=1")->assertJsonCount(7, 'data.2027-01-05');
    }

    public function test_resources_blocks_and_capacity(): void
    {
        $w0 = null;
        [$w, $s] = $this->bookableShop(['capacity' => 3, 'auto_confirm' => true], ['lift' => 1]);
        $u = self::PANEL."/{$w->id}";
        $times = fn () => $this->getJson("/api/v1/mecanicos/oficinas/{$w->slug}/horarios?service_id={$s->id}&from=2027-01-05&days=1")->assertOk()->json('data')['2027-01-05'];
        $this->assertSame([], $times());                                                       // sem elevador cadastrado não há o que oferecer
        $lift = $this->postJson("{$u}/agenda/recursos", ['kind' => 'lift', 'name' => 'Elevador 1'])->assertCreated()->json('data.0.id');
        $this->assertCount(7, $times());
        $this->postJson("/api/v1/mecanicos/oficinas/{$w->slug}/agendamentos", $this->order($s))->assertCreated()->assertJsonPath('data.status', 'confirmed');
        $this->assertSame(['13:00', '14:00', '15:00', '16:00'], $times());                      // 3 vagas, mas um elevador só
        $this->deleteJson("{$u}/agenda/recursos/{$lift}")->assertStatus(409);
        $r = $this->postJson("{$u}/agenda/bloqueios", ['kind' => 'dayoff', 'starts' => '2027-01-05T08:00', 'ends' => '2027-01-05T15:00', 'reason' => 'Curso'])->assertCreated()->assertJsonPath('meta.bookings_inside', 1);
        $this->assertSame(['15:00', '16:00'], $times());
        $this->deleteJson("{$u}/agenda/bloqueios/".$r->json('data.0.id'))->assertOk();
        $this->postJson("{$u}/agenda/bloqueios", ['kind' => 'manual', 'resource_id' => 99999, 'starts' => '2027-01-05T08:00', 'ends' => '2027-01-05T15:00'])->assertStatus(422);
        // A oficina marca por telefone; o segundo elevador libera a manhã
        $this->postJson("{$u}/agenda/recursos", ['kind' => 'lift', 'name' => 'Elevador 2'])->assertCreated();
        $this->postJson("{$u}/agendamentos", $this->order($s, ['phone' => '61955554444']))->assertCreated()->assertJsonPath('data.resources.0', 'Elevador 2')->assertJsonPath('data.source', 'panel');
        $this->postJson("{$u}/agendamentos", $this->order($s, ['phone' => '61955554443']))->assertStatus(409);
        $this->putJson("{$u}/agenda/regras", ['enabled' => true, 'rules' => ['capacity' => 0]])->assertStatus(422);
        $this->putJson("{$u}/agenda/recursos/{$lift}", ['kind' => 'lift', 'name' => 'Elevador 1', 'active' => false])->assertOk();
    }

    public function test_reminder_expiration_completion_and_retention(): void
    {
        config(['mail.default' => 'array', 'mail.from.address' => 'avisos@daquebrada.test']);
        [$w, $s] = $this->bookableShop();
        $url = "/api/v1/mecanicos/oficinas/{$w->slug}/agendamentos";
        $client = User::factory()->create();
        $this->guest();
        $token = $this->postJson($url, $this->order($s))->assertCreated()->json('data.token');
        $this->postJson($url, $this->order($s, ['time' => '14:00']))->assertCreated();
        $this->assertSame(4, Notification::where('channel', 'email')->where('status', 'sent')->count());
        Sanctum::actingAs($client);
        $this->postJson("/api/v1/mecanicos/agendamentos/{$token}/guardar")->assertOk()->assertJsonPath('data.linked', true);
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/v1/mecanicos/agendamentos/{$token}/guardar")->assertStatus(409);
        [$a, $b] = Booking::orderBy('id')->get()->all();
        Sanctum::actingAs($this->owner);
        $p = self::PANEL."/{$w->id}/agendamentos";
        $this->postJson("{$p}/{$a->id}/confirm")->assertOk();
        $svc = app(BookingService::class);
        $this->travelTo(Carbon::parse('2027-01-04 12:00', 'America/Sao_Paulo'));
        $this->assertSame([1, 0], [$svc->remind(), $svc->remind()]);
        $this->travelTo(Carbon::parse('2027-01-05 14:30', 'America/Sao_Paulo'));
        $this->assertSame(1, $svc->expire());
        $this->assertSame(['cancelled', 'system'], [$b->refresh()->status, $b->closed_by]);
        $this->postJson("{$p}/{$a->id}/start")->assertOk();
        $this->postJson("{$p}/{$a->id}/complete")->assertOk()->assertJsonPath('data.status', 'done');
        Sanctum::actingAs($client);
        $this->getJson('/api/v1/mecanicos/avisos')->assertOk()->assertJsonPath('data.0.title', 'Serviço concluído');
        $this->postJson('/api/v1/mecanicos/avisos/lidos')->assertOk();
        $this->getJson('/api/v1/mecanicos/avisos')->assertJsonPath('meta.unread', 0);
        $this->getJson('/api/v1/mecanicos/minha-conta')->assertJsonCount(1, 'data.to_review');
        $this->travelTo(Carbon::parse('2029-02-01'));
        $this->assertSame(2, $svc->purgeOld());
        $this->assertNull($a->refresh()->customer_phone);
    }

    public function test_failed_email_is_not_marked_as_sent(): void
    {
        config(['mail.default' => 'smtp', 'mail.from.address' => 'avisos@daquebrada.test']);
        Mail::shouldReceive('html')->andThrow(new \RuntimeException('caiu'));
        [$w, $s] = $this->bookableShop();
        $this->guest();
        $this->postJson("/api/v1/mecanicos/oficinas/{$w->slug}/agendamentos", $this->order($s))->assertCreated();
        $this->assertSame(['failed'], Notification::where('channel', 'email')->distinct()->pluck('status')->all());
    }

    // ------------------------------------------------------------------ Google

    private function fakeGoogle(array &$state): void
    {
        $state += ['events' => [], 'changes' => [], 'down' => false, 'scope' => 'openid email https://www.googleapis.com/auth/calendar.events.owned https://www.googleapis.com/auth/calendar.calendarlist.readonly', 'grant' => true, 'calls' => []];
        Http::fake(function ($req) use (&$state) {
            $url = $req->url();
            $state['calls'][] = $req->method().' '.strtok($url, '?');
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                $jwt = 'x.'.rtrim(strtr(base64_encode(json_encode(['email' => 'agenda@oficina.test', 'email_verified' => true])), '+/', '-_'), '=').'.y';

                return $state['grant'] ? Http::response(['access_token' => 'at', 'refresh_token' => 'rt-secreto', 'expires_in' => 3600, 'scope' => $state['scope'], 'id_token' => $jwt]) : Http::response(['error' => 'invalid_grant'], 400);
            }
            if (str_contains($url, 'oauth2.googleapis.com/revoke')) {
                return Http::response([]);
            }
            if ($state['down']) {
                return Http::response(['error' => ['message' => 'Backend Error']], 503);
            }
            if (str_contains($url, 'calendarList')) {
                return Http::response(['items' => [['id' => 'cal@x', 'summary' => 'Oficina', 'primary' => true]]]);
            }
            if ($req->method() === 'GET') {
                return str_contains($url, 'syncToken=velho') ? Http::response([], 410) : Http::response(['items' => $state['changes'], 'nextSyncToken' => 't'.count($state['calls'])]);
            }
            $id = $req->method() === 'POST' ? $req['id'] : basename(strtok($url, '?'));
            if ($req->method() === 'POST' && isset($state['events'][$id])) {
                return Http::response(['error' => ['message' => 'exists']], 409);
            }
            if ($req->method() === 'DELETE') {
                unset($state['events'][$id]);

                return Http::response('', 204);
            }
            $state['events'][$id] = $req->data();

            return Http::response(['id' => $id]);
        });
    }

    private function connect(Workshop $w): void
    {
        Sanctum::actingAs($this->owner);
        $u = self::PANEL."/{$w->id}/google";
        $auth = $this->postJson("{$u}/conectar", ['purpose' => 'calendar'])->assertOk()->json('data.url');
        parse_str((string) parse_url($auth, PHP_URL_QUERY), $q);
        $this->assertStringNotContainsString('include_granted_scopes', $auth);
        $back = $this->get("/api/v1/ai/google/callback?state={$q['state']}&code=abc")->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith("https://mecanicos.test/painel/{$w->id}?aba=google&google=concluir&chave=", $back);
        parse_str((string) parse_url($back, PHP_URL_QUERY), $b);
        // Só quem começou conclui
        Sanctum::actingAs(User::factory()->withRole('super_admin')->create());
        $this->postJson("{$u}/concluir", ['key' => $b['chave']])->assertForbidden();
        Sanctum::actingAs($this->owner);
        $this->postJson("{$u}/concluir", ['key' => $b['chave']])->assertOk()->assertJsonPath('data.calendar_id', null);
        $this->postJson("{$u}/concluir", ['key' => $b['chave']])->assertStatus(409);
        $this->getJson("{$u}/agendas")->assertOk()->assertJsonPath('data.0.id', 'cal@x');
        $this->putJson("{$u}/agendas", ['calendar_id' => 'outra'])->assertStatus(422);
        $this->putJson("{$u}/agendas", ['calendar_id' => 'cal@x'])->assertOk()->assertJsonPath('data.calendar.email', 'agenda@oficina.test')->assertJsonMissing(['refresh_token' => 'rt-secreto']);
    }

    public function test_google_calendar_mirror_and_conflicts(): void
    {
        $g = [];
        $this->fakeGoogle($g);
        // Compromisso particular da oficina: ocupa 13h–15h; evento "livre" não ocupa
        $g['changes'] = [['id' => 'dentista', 'status' => 'confirmed', 'start' => ['dateTime' => '2027-01-05T13:00:00-03:00'], 'end' => ['dateTime' => '2027-01-05T15:00:00-03:00']],
            ['id' => 'feriado', 'status' => 'confirmed', 'transparency' => 'transparent', 'start' => ['date' => '2027-01-05'], 'end' => ['date' => '2027-01-06']]];
        [$w, $s] = $this->bookableShop();
        $this->connect($w);
        $this->assertStringNotContainsString('rt-secreto', (string) json_encode(DB::table('me_google_connections')->get()));
        $this->guest();
        $times = $this->getJson("/api/v1/mecanicos/oficinas/{$w->slug}/horarios?service_id={$s->id}&from=2027-01-05&days=1")->assertJsonPath('meta.calendar_ok', true)->json('data')['2027-01-05'];
        $this->assertSame(['08:00', '09:00', '10:00', '15:00', '16:00'], $times);
        $this->postJson("/api/v1/mecanicos/oficinas/{$w->slug}/agendamentos", $this->order($s))->assertCreated();
        $this->assertSame([], $g['events']);                                                    // pedido não confirmado não vai para o Google

        Sanctum::actingAs($this->owner);
        $b = Booking::firstOrFail();
        $p = self::PANEL."/{$w->id}/agendamentos/{$b->id}";
        // Entre o pedido e a confirmação, a oficina marcou outra coisa no Google
        $this->travel(2)->minutes();
        $g['changes'] = [['id' => 'visita', 'status' => 'confirmed', 'start' => ['dateTime' => '2027-01-05T10:00:00-03:00'], 'end' => ['dateTime' => '2027-01-05T10:30:00-03:00']]];
        $this->postJson("{$p}/confirm")->assertStatus(409)->assertJsonPath('error', 'slot_conflict');
        $this->travel(2)->minutes();
        $g['changes'] = [['id' => 'visita', 'status' => 'cancelled']];
        $this->postJson("{$p}/confirm")->assertOk()->assertJsonPath('data.sync_status', 'synced');
        $this->assertCount(1, $g['events']);
        $ev = array_key_first($g['events']);
        $this->assertStringContainsString('Barulho ao frear', $g['events'][$ev]['description']);
        $this->assertSame('2027-01-05T09:00:00-03:00', $g['events'][$ev]['start']['dateTime']);

        // Mudança direto no Google: vira aviso, o banco não muda sozinho
        $g['changes'] = [['id' => $ev, 'status' => 'confirmed', 'start' => ['dateTime' => '2027-01-05T16:00:00-03:00'], 'end' => ['dateTime' => '2027-01-05T18:00:00-03:00']]];
        $this->postJson(self::PANEL."/{$w->id}/agenda/sincronizar")->assertOk();
        $this->getJson($p)->assertJsonPath('data.sync_status', 'conflict')->assertJsonPath('data.time', '09:00')->assertJsonPath('data.external_at', '2027-01-05 16:00');
        $g['changes'] = [];
        $this->postJson("{$p}/google", ['keep' => 'google'])->assertOk()->assertJsonPath('data.time', '16:00')->assertJsonPath('data.sync_status', 'synced');
        $g['changes'] = [['id' => $ev, 'status' => 'cancelled']];
        $this->postJson(self::PANEL."/{$w->id}/agenda/sincronizar")->assertOk();
        $this->postJson("{$p}/google", ['keep' => 'google'])->assertStatus(409);
        $this->postJson("{$p}/google", ['keep' => 'site'])->assertOk()->assertJsonPath('data.sync_status', 'synced');

        // Google fora do ar: o cancelamento vale aqui e fica pendente lá
        $g['changes'] = [];
        $g['down'] = true;
        $this->postJson("{$p}/cancel", ['reason' => 'Faltou peça'])->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.sync_status', 'pending');
        $this->assertDatabaseHas('me_sync_logs', ['action' => 'push', 'ok' => false]);
        $g['down'] = false;
        $this->travel(10)->minutes();
        app(GoogleAgenda::class)->reconcile();
        $this->assertSame([], $g['events']);
        $this->assertSame('none', $b->refresh()->sync_status);

        // Leitura incremental vencida (410) refaz a completa
        DB::table('me_google_connections')->update(['sync_token' => encrypt('velho', false)]);
        $this->postJson(self::PANEL."/{$w->id}/agenda/sincronizar")->assertJsonPath('data.ok', true);

        // Autorização retirada no Google: pede para conectar de novo, sem perder agendamento
        $g['grant'] = false;
        DB::table('me_google_connections')->update(['access_expires_at' => now()->subHour()]);
        $this->postJson(self::PANEL."/{$w->id}/agenda/sincronizar")->assertJsonPath('data.ok', false);
        $this->getJson(self::PANEL."/{$w->id}/google")->assertJsonPath('data.calendar.status', 'reconnect');
        $this->deleteJson(self::PANEL."/{$w->id}/google/calendar")->assertOk()->assertJsonPath('data.calendar', null);
        $this->assertContains('POST https://oauth2.googleapis.com/revoke', $g['calls']);
        $this->assertSame(0, DB::table('me_google_busy')->count());
    }

    public function test_auto_confirm_waits_for_the_workshop_when_google_is_down(): void
    {
        $g = [];
        $this->fakeGoogle($g);
        [$w, $s] = $this->bookableShop(['auto_confirm' => true]);
        $url = "/api/v1/mecanicos/oficinas/{$w->slug}/agendamentos";
        $this->guest();
        $this->getJson("/api/v1/mecanicos/oficinas/{$w->slug}/horarios?service_id={$s->id}&from=2027-01-05&days=1")->assertOk()->assertJsonPath('meta.calendar_ok', null);
        $this->postJson($url, $this->order($s))->assertCreated()->assertJsonPath('data.status', 'confirmed');
        $this->connect($w);
        $this->guest();
        $g['down'] = true;
        Carbon::setTestNow(now()->addMinutes(10));
        $this->postJson($url, $this->order($s, ['time' => '14:00']))->assertCreated()->assertJsonPath('data.status', 'pending');
    }

    public function test_google_oauth_refusals(): void
    {
        $g = ['scope' => 'openid email'];
        $this->fakeGoogle($g);
        $w = $this->workshop();
        $start = function () use ($w) {
            parse_str((string) parse_url($this->postJson(self::PANEL."/{$w->id}/google/conectar", ['purpose' => 'calendar'])->json('data.url'), PHP_URL_QUERY), $q);

            return $q['state'];
        };
        $this->assertStringEndsWith('google=escopo_negado', $this->get('/api/v1/ai/google/callback?code=a&state='.$start())->headers->get('Location'));
        $this->assertStringEndsWith('google=cancelado', $this->get('/api/v1/ai/google/callback?error=access_denied&state='.$start())->headers->get('Location'));
        $this->postJson(self::PANEL."/{$w->id}/google/conectar", ['purpose' => 'business'])->assertStatus(503);        // aguarda aprovação do Google
        $this->assertSame(0, DB::table('me_google_connections')->count());
    }

    public function test_google_place_rating_is_live_and_never_stored(): void
    {
        $w = $this->workshop();
        $u = self::PANEL."/{$w->id}/google";
        $this->getJson("{$u}/buscar?q=Oficina")->assertStatus(503);
        config(['services.google_maps.server_key' => 'srv', 'services.google_maps.browser_key' => 'web', 'onibus.mecanicos.google_daily_limit' => 5]);
        Http::fake(['places.googleapis.com/v1/places:searchText' => Http::response(['places' => [['id' => 'ChIJ_oficina_rita', 'displayName' => ['text' => 'Oficina da Rita'], 'formattedAddress' => 'Rua 1, 10', 'googleMapsUri' => 'https://maps.google.com/?cid=1']]]),
            'places.googleapis.com/v1/places/*' => Http::response(['id' => 'ChIJ_oficina_rita', 'rating' => 4.7, 'userRatingCount' => 88, 'googleMapsUri' => 'https://maps.google.com/?cid=1', 'googleMapsLinks' => ['reviewsUri' => 'https://maps.google.com/r']])]);
        $this->getJson("{$u}/buscar?q=Oficina da Rita")->assertOk()->assertJsonPath('data.0.place_id', 'ChIJ_oficina_rita');
        $this->putJson("{$u}/local", ['place_id' => 'ChIJ_oficina_rita'])->assertOk()->assertJsonPath('data.google_state', 'found')->assertJsonPath('data.verified', false);
        $this->postJson("{$u}/reivindicar")->assertOk()->assertJsonPath('data.google_state', 'claimed')->assertJsonPath('data.verified', false);
        $this->getJson("{$u}/local")->assertOk();
        $pub = "/api/v1/mecanicos/oficinas/{$w->slug}";
        $this->getJson("{$pub}/google")->assertOk()->assertJsonPath('data.rating', 4.7)->assertJsonPath('data.count', 88);
        $this->assertNull($w->refresh()->rating_avg);                                                            // nunca se mistura com a interna
        $this->assertStringNotContainsString('4.7', (string) json_encode(DB::table('me_workshops')->first()));
        $this->getJson('/api/v1/mecanicos/oficinas?nota_google=4.5')->assertOk()->assertJsonPath('data.0.google.rating', 4.7);
        $this->getJson('/api/v1/mecanicos/oficinas?nota_google=4.8')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("{$pub}/google")->assertOk()->assertJsonPath('data', null);                                // teto do dia atingido
        $this->patchJson(self::PANEL."/{$w->id}", ['rating_avg' => 500, 'google_state' => 'verified'])->assertOk();
        $this->assertSame([null, 'claimed'], [$w->refresh()->rating_avg, $w->google_state]);

        $o = $this->workshop(['address_number' => '5'], User::factory()->create(), 'Copiona');
        $this->putJson(self::PANEL."/{$o->id}/google/local", ['place_id' => 'ChIJ_oficina_rita'])->assertStatus(409);
        // Equipe só confirma a propriedade descrevendo a prova
        Sanctum::actingAs(User::factory()->withRole('mechanic_admin')->create());
        $this->postJson("/api/v1/admin/mecanicos/oficinas/{$w->id}/propriedade", ['verified' => true])->assertStatus(422);
        $this->postJson("/api/v1/admin/mecanicos/oficinas/{$w->id}/propriedade", ['verified' => true, 'evidence' => 'Cartão CNPJ conferido com o endereço'])->assertOk()->assertJsonPath('data.google_state', 'verified');
    }

    public function test_business_profile_ownership(): void
    {
        config(['onibus.mecanicos.business_profile_enabled' => true]);
        $w = $this->workshop();
        $w->update(['google_place_id' => 'ChIJ_oficina_rita', 'google_state' => 'claimed']);
        $u = self::PANEL."/{$w->id}/google";
        $this->postJson("{$u}/verificar")->assertStatus(409);
        $w->connections()->create(['purpose' => 'business', 'refresh_token' => 'r', 'access_token' => 'a', 'access_expires_at' => now()->addHour(), 'status' => 'active']);
        $loc = [['name' => 'locations/1', 'title' => 'Outra', 'metadata' => ['placeId' => 'ChIJ_outra', 'hasVoiceOfMerchant' => true]]];
        Http::fake(['mybusinessaccountmanagement.googleapis.com/*' => Http::response(['accounts' => [['name' => 'accounts/1']]]), 'mybusinessbusinessinformation.googleapis.com/*' => function () use (&$loc) {
            return Http::response(['locations' => $loc]);
        }]);
        $this->postJson("{$u}/verificar")->assertStatus(422)->assertJsonPath('error', 'not_manager');
        $loc[] = ['name' => 'locations/2', 'title' => 'Rita', 'metadata' => ['placeId' => 'ChIJ_oficina_rita', 'hasVoiceOfMerchant' => false]];
        $this->postJson("{$u}/verificar")->assertOk()->assertJsonPath('data.google_state', 'claimed');
        $loc[1]['metadata']['hasVoiceOfMerchant'] = true;
        $this->postJson("{$u}/verificar")->assertOk()->assertJsonPath('data.google_state', 'verified')->assertJsonPath('data.verified', true);
    }

    // ------------------------------------------------------------------ administração, SEO e privacidade

    public function test_admin_panel(): void
    {
        [$w, $s] = $this->bookableShop();
        $this->postJson("/api/v1/mecanicos/oficinas/{$w->slug}/agendamentos", $this->order($s))->assertCreated();
        $a = '/api/v1/admin/mecanicos';
        $this->getJson($a)->assertForbidden();
        Sanctum::actingAs(User::factory()->withRole('super_admin')->create());
        $this->getJson($a)->assertOk()->assertJsonPath('data.workshops.approved', 1)->assertJsonPath('data.mechanics', 1)->assertJsonPath('data.bookings.pending', 1);
        $this->getJson("{$a}/oficinas?q=rita&status=approved&municipality_id={$this->city()->id}")->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("{$a}/oficinas", ['name' => 'Feita pela equipe', 'owner_email' => 'ninguem@x.test'])->assertStatus(422);
        $id = $this->postJson("{$a}/oficinas", ['name' => 'Feita pela equipe', 'owner_email' => 'RITA@oficina.test'])->assertCreated()->json('data.id');
        $this->assertSame($this->owner->id, Workshop::find($id)->owner_user_id);
        $this->deleteJson("{$a}/oficinas/{$id}")->assertOk();
        $this->postJson("{$a}/oficinas/{$w->id}/destaque", ['until' => '2027-02-01'])->assertOk();
        $this->getJson('/api/v1/mecanicos/oficinas')->assertJsonPath('data.0.sponsored', true);

        $c = collect($this->postJson("{$a}/categorias", ['name' => 'Vidros automotivos', 'icon' => 'car'])->assertCreated()->json('data'))->firstWhere('slug', 'vidros-automotivos');
        $this->putJson("{$a}/categorias/{$c['id']}", ['name' => 'Vidros', 'icon' => 'car', 'active' => false])->assertOk();
        $this->putJson("{$a}/categorias/ordem", ['ids' => [$c['id']]])->assertOk()->assertJsonPath('data.0.id', $c['id']);
        $this->deleteJson("{$a}/categorias/{$c['id']}")->assertOk();
        $this->deleteJson("{$a}/categorias/".Category::where('slug', 'freios')->value('id'))->assertStatus(409);
        $this->getJson("{$a}/categorias")->assertOk()->assertJsonCount(23, 'data');
        $city = Municipality::whereNotIn('id', DB::table('me_cities')->pluck('municipality_id'))->value('id');
        $cid = collect($this->postJson("{$a}/cidades", ['municipality_id' => $city, 'active' => true])->assertCreated()->json('data'))->firstWhere('municipality_id', $city)['id'];
        $this->putJson("{$a}/cidades/{$cid}", ['active' => false, 'intro' => 'Texto'])->assertOk();
        $this->getJson("{$a}/cidades")->assertOk()->assertJsonCount(5, 'data');

        foreach (['fotos', 'videos', 'servicos', 'avaliacoes'] as $t) {
            $this->getJson("{$a}/conteudo/{$t}?q=rita")->assertOk();
        }
        $this->postJson("{$a}/conteudo/servicos/{$s->id}/ocultar", ['on' => true])->assertOk();
        $this->getJson("/api/v1/mecanicos/oficinas/{$w->slug}")->assertJsonCount(0, 'data.services')->assertJsonPath('data.booking', false);
        $body = $this->getJson("{$a}/agendamentos")->assertOk()->assertJsonCount(1, 'data')->getContent();
        $this->assertStringNotContainsString('João', $body);
        foreach (['mecanicos', 'clientes', 'administradores'] as $t) {
            $this->getJson("{$a}/usuarios?tipo={$t}")->assertOk();
        }
        $this->postJson("{$a}/administradores", ['email' => 'rita@oficina.test'])->assertCreated();
        $this->getJson("{$a}/usuarios?tipo=administradores")->assertJsonPath('data.0.email', 'rita@oficina.test');
        $this->deleteJson("{$a}/administradores/{$this->owner->id}")->assertOk();
        $this->assertStringNotContainsString('"sec"', $this->getJson("{$a}/integracoes")->assertOk()->getContent());
        $this->assertStringContainsString('Oficina da Rita', $this->get("{$a}/relatorio.csv")->assertOk()->getContent());
        $this->getJson("{$a}/auditoria")->assertOk()->assertJsonPath('data.0.action', 'report_exported');
        Sanctum::actingAs(User::factory()->withRole('mechanic_admin')->create());
        $this->getJson("{$a}/auditoria")->assertForbidden();
        $this->postJson("{$a}/administradores", ['email' => 'rita@oficina.test'])->assertForbidden();
        Sanctum::actingAs(User::factory()->withRole('commercial_manager')->create());
        $this->getJson("{$a}/oficinas/{$w->id}")->assertForbidden();
        $this->getJson("{$a}/oficinas")->assertOk();
    }

    public function test_seo_pages(): void
    {
        $w = $this->workshop(['about' => 'Freios <script>alert(1)</script> e suspensão']);
        $w->update(['rating_avg' => 460, 'rating_count' => 2]);
        $this->guest();
        $html = $this->get("/api/v1/mecanicos/og/oficina/{$w->slug}")->assertOk()->getContent();
        $this->assertStringContainsString('"@type":"AutoRepair"', str_replace([' ', "\n"], '', $html));
        $this->assertStringContainsString('Oficina da Rita: Suspensão em Luziânia/GO', $html);
        $this->assertStringNotContainsString('<script>alert', $html);
        $this->get('/api/v1/mecanicos/og/cidade/luziania-go')->assertOk()->assertSee('Oficinas mecânicas em Luziânia/GO');
        $this->get('/api/v1/mecanicos/og/especialidade/freios')->assertOk()->assertSee('Oficina da Rita');
        $this->get('/api/v1/mecanicos/og/especialidade/nada')->assertNotFound();
        $xml = $this->get('/api/v1/mecanicos/sitemap.xml')->assertOk()->getContent();
        foreach (["/oficina/{$w->slug}", '/oficinas/luziania-go', '/oficinas/novo-gama-go', '/especialidade/freios'] as $p) {
            $this->assertStringContainsString("https://mecanicos.test{$p}<", $xml);
        }
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_account_deletion_clears_personal_data(): void
    {
        [$w, $s] = $this->bookableShop();
        $client = User::factory()->create();
        Sanctum::actingAs($client);
        $this->postJson("/api/v1/mecanicos/oficinas/{$w->slug}/agendamentos", $this->order($s))->assertCreated()->assertJsonPath('data.linked', true);
        $this->putJson("/api/v1/mecanicos/oficinas/{$w->slug}/minha-avaliacao", ['service' => 5, 'quality' => 5, 'deadline' => 5, 'organization' => 5, 'value' => 5])->assertCreated();
        app(MechanicPrivacy::class)->forget($client);
        $b = Booking::firstOrFail();
        $this->assertSame([null, null, 'cancelled'], [$b->customer_name, $b->customer_user_id, $b->status]);
        $this->assertSame([0, null], [Review::count(), $w->refresh()->rating_avg]);
        app(MechanicPrivacy::class)->forget($this->owner);
        $this->assertNull(Workshop::withTrashed()->find($w->id)->document);
        $this->assertSoftDeleted('me_workshops', ['id' => $w->id]);
        $this->assertSame(0, Resource::count() + Member::count());
    }
}
