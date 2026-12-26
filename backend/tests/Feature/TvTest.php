<?php

namespace Tests\Feature;

use App\Domains\Administration\Models\AuditLog;
use App\Domains\Identity\Models\User;
use App\Domains\Tv\Models\TvBanner;
use App\Domains\Tv\Models\TvBlock;
use App\Domains\Tv\Models\TvCategory;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvMedia;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Models\TvReport;
use App\Domains\Tv\Models\TvStream;
use App\Domains\Tv\Models\TvUpload;
use App\Domains\Tv\Services\ProgramService;
use App\Domains\Tv\Services\ScheduleService;
use App\Domains\Tv\Services\TvPrivacy;
use App\Domains\Tv\Services\UploadService;
use App\Domains\Tv\Support\TvSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** TV da Quebrada (ADR-103): programas, aprovação, grade, ao vivo, audiência, permissões, denúncias e páginas públicas. */
class TvTest extends TestCase
{
    use RefreshDatabase;

    private const A = '/api/v1/admin/tv';

    private const P = '/api/v1/tv';

    private User $boss;

    private User $editor;

    private User $collab;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Http::preventStrayRequests();
        Storage::fake('public');
        // Segunda-feira, 8h em Brasília
        Carbon::setTestNow(Carbon::parse('2027-01-04 08:00', 'America/Sao_Paulo')->utc());
        $this->boss = User::factory()->withRole('super_admin')->create();
        $this->editor = User::factory()->withRole('tv_editor')->create(['name' => 'Edi Tor']);
        $this->collab = User::factory()->withRole('tv_contributor')->create(['name' => 'Cola Borador', 'email' => 'cola@tv.test']);
        config(['onibus.tv_frontend_url' => 'https://tv.exemplo.com.br', 'services.youtube.key' => '']);
    }

    private function cat(string $slug = 'cultura'): int
    {
        return TvCategory::where('slug', $slug)->value('id');
    }

    private function yt(): string
    {
        return 'https://www.youtube.com/watch?v='.str_pad((string) ++$this->n, 11, 'a', STR_PAD_LEFT);
    }

    private function video(array $x = []): array
    {
        return $x + ['video_url' => $this->yt(), 'duration' => '10:00', 'owner_name' => 'Banda da Rua', 'rights' => 'authorized', 'origin' => 'Canal da banda', 'rights_note' => 'Autorização por e-mail'];
    }

    private function fields(array $x = []): array
    {
        return $x + ['title' => 'Show da Quebrada', 'description' => 'Show gravado na praça.', 'category_id' => $this->cat(), 'subcategory_id' => $this->cat('cultura-shows'), 'kind' => 'single', 'rating' => 'L'] + $this->video();
    }

    /** Programa publicado pelo superadministrador. */
    private function published(array $x = []): TvProgram
    {
        Sanctum::actingAs($this->boss);
        $id = $this->postJson(self::A.'/programas', $this->fields($x))->assertCreated()->json('data.id');
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish'])->assertOk()->assertJsonPath('data.status', 'published');

        return TvProgram::findOrFail($id);
    }

    public function test_estrutura_inicial_e_catalogo(): void
    {
        $r = $this->getJson(self::P.'/catalogo')->assertOk();
        $this->assertSame(['noticiarios', 'cultura', 'lazer', 'turismo', 'gastronomia', 'moda'], array_column($r->json('data.channels'), 'slug'));
        $this->assertSame('America/Sao_Paulo', $r->json('data.timezone'));
        // Sem conteúdo cadastrado, nenhuma fileira é inventada
        $this->assertSame(['hero', 'live'], array_column($this->getJson(self::P.'/inicio')->assertOk()->json('data.blocks'), 'type'));
        $this->getJson(self::P.'/agora')->assertOk()->assertJsonPath('data.live', [])->assertJsonPath('data.on_air', null);
        $this->getJson(self::P.'/canais/nao-existe')->assertNotFound();
    }

    public function test_cadastra_publica_edita_e_despublica(): void
    {
        $p = $this->published(['title' => 'Show da Quebrada']);
        $this->assertSame('show-da-quebrada', $p->slug);
        $d = $this->getJson(self::P.'/programas/show-da-quebrada')->assertOk()->assertJsonPath('data.duration', 600)->assertJsonPath('data.category.slug', 'cultura');
        // Endereço do vídeo, direitos e quem cadastrou não saem na página do programa
        $this->assertStringNotContainsString('Banda da Rua', $d->getContent());
        $this->assertStringNotContainsString('created_by', $d->getContent());
        $this->assertContains('recent', array_column($this->getJson(self::P.'/inicio')->json('data.blocks'), 'type'));
        $this->getJson(self::P.'/canais/cultura?categoria=cultura-shows')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.categories.0.slug', 'cultura-shows');
        $this->getJson(self::P.'/busca?q=quebrada')->assertOk()->assertJsonPath('data.0.slug', 'show-da-quebrada');

        // Trocar canal e título aparece no site sem mudar o endereço
        $video = $this->getJson(self::A."/programas/{$p->id}")->json('data.video.video_url');
        $this->putJson(self::A."/programas/{$p->id}", $this->fields(['title' => 'Show na Praça', 'category_id' => $this->cat('lazer'), 'subcategory_id' => null, 'video_url' => $video]))->assertOk()->assertJsonPath('data.status', 'published');
        $this->getJson(self::P.'/programas/show-da-quebrada')->assertJsonPath('data.title', 'Show na Praça')->assertJsonPath('data.category.slug', 'lazer');

        $this->postJson(self::A."/programas/{$p->id}/acao", ['action' => 'unpublish'])->assertOk();
        $this->getJson(self::P.'/programas/show-da-quebrada')->assertNotFound();
        $this->deleteJson(self::A."/programas/{$p->id}")->assertOk();
        $this->assertSoftDeleted('tv_programs', ['id' => $p->id]);
        $this->assertTrue(AuditLog::where('action', 'tv.program_deleted')->where('user_id', $this->boss->id)->exists());
    }

    public function test_publicacao_exige_video_descricao_e_direitos(): void
    {
        Sanctum::actingAs($this->boss);
        $id = $this->postJson(self::A.'/programas', $this->fields(['description' => null, 'owner_name' => null, 'rights' => null]))->assertCreated()->json('data.id');
        $r = $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish'])->assertStatus(422);
        foreach (['a descrição', 'o responsável pelo conteúdo', 'a autorização de exibição'] as $t) {
            $this->assertStringContainsString($t, $r->json('message'));
        }
        // Tirar o vídeo de um programa no ar tira o programa do ar
        $p = $this->published(['title' => 'Outro']);
        $this->putJson(self::A."/programas/{$p->id}", $this->fields(['title' => 'Outro', 'video_url' => '']))->assertOk()->assertJsonPath('data.status', 'unpublished');
    }

    public function test_direito_vencido_sai_do_ar(): void
    {
        $p = $this->published(['rights_until' => '2027-01-05']);
        $this->getJson(self::P."/programas/{$p->slug}")->assertOk();
        Carbon::setTestNow(Carbon::parse('2027-01-05 23:30', 'America/Sao_Paulo')->utc());
        $this->getJson(self::P."/programas/{$p->slug}")->assertOk();
        Carbon::setTestNow(Carbon::parse('2027-01-06 00:10', 'America/Sao_Paulo')->utc());
        $this->getJson(self::P."/programas/{$p->slug}")->assertNotFound();
    }

    public function test_publicacao_agendada(): void
    {
        Sanctum::actingAs($this->boss);
        $id = $this->postJson(self::A.'/programas', $this->fields())->json('data.id');
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish', 'publish_at' => '2027-01-04T20:00'])->assertOk()->assertJsonPath('data.status_label', 'Agendado')->assertJsonPath('data.publish_at', '2027-01-04T20:00');
        $this->getJson(self::P.'/programas/show-da-quebrada')->assertNotFound();
        $this->getJson(self::A.'/programas?status=scheduled')->assertJsonPath('meta.total', 1);
        Carbon::setTestNow(Carbon::parse('2027-01-04 20:01', 'America/Sao_Paulo')->utc());
        $this->getJson(self::P.'/programas/show-da-quebrada')->assertOk();
    }

    public function test_fontes_de_video_so_de_dominio_liberado(): void
    {
        Sanctum::actingAs($this->boss);
        $this->postJson(self::A.'/programas', $this->fields(['video_url' => 'https://videos.exemplo.com.br/a.mp4']))->assertStatus(422)->assertJsonPath('error', 'host_not_allowed');
        $set = ['slogan' => 'Oi TV', 'timezone' => 'America/Sao_Paulo', 'require_approval' => true, 'editors_publish' => true, 'editors_approve' => false];
        $this->putJson(self::A.'/configuracoes', $set + ['media_hosts' => ['127.0.0.1']])->assertStatus(422);
        $this->putJson(self::A.'/configuracoes', $set + ['media_hosts' => ['https://exemplo.com.br/']])->assertOk()->assertJsonPath('data.media_hosts', ['exemplo.com.br']);
        $id = $this->postJson(self::A.'/programas', $this->fields(['video_url' => 'https://videos.exemplo.com.br/a.mp4']))->assertCreated()->assertJsonPath('data.video.provider', 'mp4')->json('data.id');
        // Arquivo próprio não tem miniatura: a capa passa a ser obrigatória
        $this->assertStringContainsString('a capa', $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish'])->assertStatus(422)->json('message'));
        $this->postJson(self::A.'/programas', $this->fields(['video_url' => '<script>alert(1)</script>']))->assertStatus(422);
        $this->postJson(self::A.'/programas', $this->fields(['video_url' => 'https://www.facebook.com/x/videos/123']))->assertStatus(422);
        // O mesmo vídeo não entra em dois programas
        $u = $this->yt();
        $this->postJson(self::A.'/programas', $this->fields(['video_url' => $u]))->assertCreated();
        $this->postJson(self::A.'/programas', $this->fields(['video_url' => $u]))->assertStatus(422)->assertJsonPath('error', 'duplicate_video');
    }

    public function test_colaborador_envia_e_superadministrador_aprova(): void
    {
        Sanctum::actingAs($this->collab);
        $id = $this->postJson(self::A.'/programas', $this->fields(['featured' => true, 'sponsor_name' => 'Loja X', 'suggested_at' => '2027-01-10T20:00', 'suggestion_note' => 'Horário nobre']))->assertCreated()->assertJsonPath('data.featured', false)->assertJsonPath('data.sponsor_name', null)->json('data.id');
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish'])->assertForbidden();
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'submit'])->assertOk()->assertJsonPath('data.status', 'review');
        foreach (['/grade', '/transmissoes', '/canais', '/banners', '/blocos', '/audiencia', '/denuncias', '/equipe', '/configuracoes', '/auditoria'] as $path) {
            $this->getJson(self::A.$path)->assertForbidden();
        }

        // Com a regra padrão, o editor vê, mas não aprova
        Sanctum::actingAs($this->editor);
        $this->getJson(self::A.'/programas?status=review')->assertJsonPath('meta.total', 1);
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish'])->assertForbidden();

        Sanctum::actingAs($this->boss);
        $this->getJson('/api/v1/admin/pending')->assertOk();
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'reject'])->assertStatus(422);
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'reject', 'note' => 'Troque a capa.'])->assertOk();
        Sanctum::actingAs($this->collab);
        $this->getJson(self::A."/programas/{$id}")->assertJsonPath('data.review_note', 'Troque a capa.');
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'submit'])->assertOk();
        Sanctum::actingAs($this->boss);
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish'])->assertOk();

        // Depois de aprovado, o colaborador não troca o conteúdo
        Sanctum::actingAs($this->collab);
        $this->putJson(self::A."/programas/{$id}", $this->fields(['title' => 'Trocado']))->assertForbidden();
        $this->deleteJson(self::A."/programas/{$id}")->assertForbidden();
        // E não enxerga o que é dos outros
        $other = $this->published(['title' => 'Da equipe']);
        Sanctum::actingAs($this->collab);
        $this->getJson(self::A."/programas/{$other->id}")->assertNotFound();
        $this->getJson(self::A.'/programas')->assertJsonPath('meta.total', 1);
        $this->postJson(self::A."/imagens/programa-capa/{$other->id}", ['photo' => UploadedFile::fake()->image('a.jpg', 800, 600)])->assertNotFound();
    }

    public function test_regras_de_publicacao_configuraveis(): void
    {
        TvSettings::save(['require_approval' => false]);
        Sanctum::actingAs($this->collab);
        $id = $this->postJson(self::A.'/programas', $this->fields())->json('data.id');
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish'])->assertOk();

        TvSettings::save(['require_approval' => true, 'editors_publish' => false]);
        Sanctum::actingAs($this->editor);
        $id = $this->postJson(self::A.'/programas', $this->fields(['title' => 'Do editor']))->json('data.id');
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish'])->assertForbidden();
        TvSettings::save(['editors_publish' => true, 'editors_approve' => true]);
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish'])->assertOk();
    }

    public function test_serie_com_temporadas_e_episodios(): void
    {
        Sanctum::actingAs($this->collab);
        $id = $this->postJson(self::A.'/programas', $this->fields(['title' => 'Jornal da Quebrada', 'kind' => 'series', 'category_id' => $this->cat('noticiarios'), 'subcategory_id' => null]))->assertCreated()->json('data.id');
        $e1 = $this->postJson(self::A."/programas/{$id}/episodios", ['title' => 'Primeira edição', 'season' => 1, 'number' => 1] + $this->video())->assertCreated()->json('meta.episode_id');
        $this->postJson(self::A."/programas/{$id}/episodios", ['title' => 'Sem vídeo', 'season' => 1, 'number' => 2])->assertCreated();
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'submit'])->assertOk()->assertJsonPath('data.episodes.0.status', 'review')->assertJsonPath('data.episodes.1.status', 'draft');
        Sanctum::actingAs($this->boss);
        $this->postJson(self::A."/programas/{$id}/acao", ['action' => 'publish'])->assertOk();
        $d = $this->getJson(self::P.'/programas/jornal-da-quebrada')->assertOk();
        $this->assertSame([$e1], array_column($d->json('data.list'), 'id'));
        $this->assertSame(1, $d->json('data.list.0.season'));

        // Episódio novo num programa no ar espera aprovação
        Sanctum::actingAs($this->collab);
        $e3 = $this->postJson(self::A."/programas/{$id}/episodios", ['title' => 'Segunda edição', 'season' => 2, 'number' => 1] + $this->video())->assertCreated()->json('meta.episode_id');
        $this->postJson(self::A."/programas/{$id}/episodios/{$e3}/acao", ['action' => 'publish'])->assertForbidden();
        $this->postJson(self::A."/programas/{$id}/episodios/{$e3}/acao", ['action' => 'submit'])->assertOk();
        $this->putJson(self::A."/programas/{$id}/episodios/{$e1}", ['title' => 'Mudei'])->assertForbidden();
        Sanctum::actingAs($this->boss);
        $this->getJson(self::A.'/programas?status=review')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.episodes_review', 1);
        $this->postJson(self::A."/programas/{$id}/episodios/{$e3}/acao", ['action' => 'publish'])->assertOk();
        $this->assertCount(2, $this->getJson(self::P.'/programas/jornal-da-quebrada')->json('data.list'));
        $this->putJson(self::A."/programas/{$id}/episodios/ordem", ['ids' => [$e3, $e1]])->assertOk();
        $this->assertSame([$e3, $e1], array_column($this->getJson(self::P.'/programas/jornal-da-quebrada')->json('data.list'), 'id'));
        $this->deleteJson(self::A."/programas/{$id}/episodios/{$e3}")->assertOk();
        // Episódio de outro programa não é alcançado por este endereço
        $x = $this->published(['title' => 'Avulso'])->episodes()->first();
        $this->deleteJson(self::A."/programas/{$id}/episodios/{$x->id}")->assertNotFound();
    }

    public function test_duplicar_pessoas_e_capas(): void
    {
        Sanctum::actingAs($this->boss);
        $person = $this->postJson(self::A.'/pessoas', ['name' => 'Dona Cida', 'bio' => 'Apresentadora'])->assertCreated()->json('data.id');
        $p = $this->published(['hosts' => [$person], 'guests' => [$person, 9999]]);
        $this->post(self::A."/imagens/programa-capa/{$p->id}", ['photo' => UploadedFile::fake()->image('capa.jpg', 1200, 800)])->assertOk();
        $cover = $p->fresh()->cover_path;
        Storage::disk('public')->assertExists($cover);
        $this->postJson(self::A."/imagens/programa-capa/{$p->id}", ['photo' => UploadedFile::fake()->create('x.svg', 10, 'image/svg+xml')])->assertStatus(422);
        $this->getJson(self::P."/programas/{$p->slug}")->assertJsonPath('data.hosts.0.name', 'Dona Cida')->assertJsonCount(1, 'data.guests');
        $this->deleteJson(self::A."/pessoas/{$person}")->assertStatus(409);

        $n = $this->postJson(self::A."/programas/{$p->id}/duplicar")->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.hosts', [$person])->assertJsonPath('data.video.video_url', '')->json('data.id');
        $copy = TvProgram::find($n)->cover_path;
        $this->assertNotSame($cover, $copy);
        $this->deleteJson(self::A."/imagens/programa-capa/{$p->id}")->assertOk();
        Storage::disk('public')->assertMissing($cover);
        Storage::disk('public')->assertExists($copy);
    }

    public function test_canais_excluir_move_os_programas(): void
    {
        $p = $this->published();
        $moda = $this->cat('moda');
        $this->postJson(self::A.'/canais', ['name' => 'Programação'])->assertCreated();
        $this->assertSame('programacao-2', TvCategory::where('name', 'Programação')->value('slug'));       // endereço reservado
        $this->deleteJson(self::A.'/canais/'.$this->cat())->assertStatus(409);
        $this->deleteJson(self::A.'/canais/'.$this->cat(), ['move_to' => $this->cat('cultura-shows')])->assertStatus(422);
        $this->deleteJson(self::A.'/canais/'.$this->cat(), ['move_to' => $moda])->assertOk();
        $this->assertSame([$moda, null], [$p->fresh()->category_id, $p->fresh()->subcategory_id]);
        $this->getJson(self::P.'/canais/cultura')->assertNotFound();
        $this->putJson(self::A."/canais/{$moda}", ['name' => 'Moda e beleza', 'description' => 'Nova', 'icon' => 'star', 'active' => false])->assertOk();
        $this->getJson(self::P."/programas/{$p->slug}")->assertNotFound();
        $this->putJson(self::A.'/canais/ordem', ['ids' => [$this->cat('turismo'), $this->cat('lazer')]])->assertOk();
        $this->assertSame('turismo', $this->getJson(self::P.'/catalogo')->json('data.channels.0.slug'));
    }

    public function test_banners_e_blocos(): void
    {
        $p = $this->published();
        $id = $this->postJson(self::A.'/banners', ['title' => 'Estreia', 'program_id' => $p->id, 'starts_at' => '2027-01-04T12:00', 'ends_at' => '2027-01-05T12:00'])->assertCreated()->json('data.id');
        $this->post(self::A."/imagens/banner/{$id}", ['photo' => UploadedFile::fake()->image('b.jpg', 1920, 1080)])->assertOk();
        $hero = fn () => $this->getJson(self::P.'/inicio')->json('data.blocks.0.banners');
        $this->assertSame([], $hero());
        Carbon::setTestNow(Carbon::parse('2027-01-04 12:01', 'America/Sao_Paulo')->utc());
        $this->assertSame($p->slug, $hero()[0]['program']);
        $this->postJson(self::A.'/banners', ['title' => 'X', 'starts_at' => '2027-01-05T12:00', 'ends_at' => '2027-01-04T12:00'])->assertStatus(422);

        $live = TvBlock::where('type', 'live')->first();
        $this->putJson(self::A."/blocos/{$live->id}", ['title' => 'Ao vivo', 'active' => false])->assertOk();
        $this->assertNotContains('live', array_column($this->getJson(self::P.'/inicio')->json('data.blocks'), 'type'));
        $this->postJson(self::A.'/blocos', ['type' => 'live', 'title' => 'Outro'])->assertStatus(422);
        $this->postJson(self::A.'/blocos', ['type' => 'category', 'title' => 'Bandas'])->assertStatus(422);
        $this->postJson(self::A.'/blocos', ['type' => 'category', 'title' => 'Shows na capa', 'category_id' => $this->cat('cultura-shows')])->assertCreated();
        $b = collect($this->getJson(self::P.'/inicio')->json('data.blocks'))->firstWhere('title', 'Shows na capa');
        $this->assertSame('/cultura?categoria=cultura-shows', $b['link']);
    }

    public function test_grade_conflito_copia_e_estados(): void
    {
        $p = $this->published();
        Sanctum::actingAs($this->editor);
        $slot = fn (array $x) => $this->postJson(self::A.'/grade', $x + ['minutes' => 60]);
        $a = $slot(['starts_at' => '2027-01-04T08:00', 'program_id' => $p->id])->assertCreated()->json('data.id');
        $slot(['starts_at' => '2027-01-04T08:30', 'title' => 'Outro'])->assertStatus(409)->assertJsonPath('error', 'slot_taken');
        $slot(['starts_at' => '2027-01-04T09:00', 'title' => 'Shows da Comunidade', 'category_id' => $this->cat()])->assertCreated();
        $slot(['starts_at' => '2027-01-04T07:00'])->assertStatus(422);
        $slot(['starts_at' => '2027-01-04T07:00', 'title' => 'Bom dia'])->assertCreated();

        $g = $this->getJson(self::P.'/programacao')->assertOk()->assertJsonPath('meta.today', '2027-01-04');
        $this->assertSame(['ended', 'on_air', 'scheduled'], array_column($g->json('data'), 'status'));
        $this->assertSame('2027-01-04T11:00:00+00:00', $g->json('data.1.starts_at'));
        $this->getJson(self::P.'/programacao?canal=cultura')->assertJsonCount(2, 'data');
        $this->getJson(self::P.'/programacao?categoria=cultura-shows')->assertJsonCount(1, 'data');
        // No ar pela grade não é "ao vivo"
        $now = $this->getJson(self::P.'/agora')->assertJsonPath('data.live', [])->assertJsonPath('data.on_air.id', $a);
        $this->assertSame(0, $now->json('data.on_air.offset'));
        Carbon::setTestNow(now()->addMinutes(5));
        $ep = $p->episodes()->first();
        $this->postJson(self::P.'/assistir', ['episode' => $ep->id, 'slot' => $a])->assertOk()->assertJsonPath('data.offset', 300);

        $this->postJson(self::A.'/grade/copiar', ['de' => '2027-01-04', 'para' => ['2027-01-04', '2027-01-05', '2027-01-06']])->assertCreated()->assertJsonPath('data.created', 6);
        $this->postJson(self::A.'/grade/copiar', ['de' => '2027-01-04', 'para' => ['2027-01-05']])->assertJsonPath('data.created', 0)->assertJsonPath('data.skipped', 3);
        $this->assertCount(9, $this->getJson(self::P.'/programacao?dias=7')->json('data'));
        // O que está na grade não some por engano
        Sanctum::actingAs($this->boss);
        $this->deleteJson(self::A."/programas/{$p->id}")->assertStatus(409)->assertJsonPath('error', 'on_grid');
        $this->putJson(self::A."/grade/{$a}", ['starts_at' => '2027-01-04T08:00', 'minutes' => 60, 'program_id' => $p->id, 'cancelled' => true])->assertOk();
        $this->getJson(self::P.'/agora')->assertJsonPath('data.on_air', null);
        $this->deleteJson(self::A."/grade/{$a}")->assertOk();
    }

    private function stream(string $url, array $x = []): int
    {
        Sanctum::actingAs($this->boss);

        return $this->postJson(self::A.'/transmissoes', $x + ['title' => 'Festa ao vivo', 'url' => $url, 'rating' => 'L', 'owner_name' => 'TV', 'rights' => 'own', 'category_id' => $this->cat(), 'starts_at' => '2027-01-04T08:00', 'ends_at' => '2027-01-04T10:00'])->assertCreated()->json('data.id');
    }

    public function test_ao_vivo_hls_so_com_sinal(): void
    {
        TvSettings::save(['media_hosts' => ['exemplo.com.br']]);
        $body = '<html>nada</html>';
        Http::fake(['https://live.exemplo.com.br/*' => function () use (&$body) {
            return Http::response($body);
        }]);
        $id = $this->stream('https://live.exemplo.com.br/tv/index.m3u8');
        $this->postJson(self::A."/transmissoes/{$id}/acao", ['action' => 'start'])->assertStatus(422)->assertJsonPath('error', 'no_signal');
        $this->getJson(self::P.'/agora')->assertJsonPath('data.live', []);
        $this->postJson(self::P.'/assistir', ['stream' => $id])->assertNotFound();

        $body = "#EXTM3U\n#EXTINF:4,\na.ts\n";
        $this->postJson(self::A."/transmissoes/{$id}/acao", ['action' => 'start'])->assertOk()->assertJsonPath('data.signal', 'ok');
        $this->getJson(self::P.'/agora')->assertJsonPath('data.live.0.id', $id)->assertJsonPath('data.live.0.status', 'live');
        $this->postJson(self::P.'/assistir', ['stream' => $id])->assertOk()->assertJsonPath('data.live', true)->assertJsonPath('data.provider', 'hls');

        // Três conferências sem sinal: o site para de dizer que é ao vivo; o sinal voltou, volta
        $body = '';
        $svc = app(ScheduleService::class);
        $svc->watch();
        $svc->watch();
        $this->assertTrue(TvStream::find($id)->isOnAir());
        $svc->watch();
        $this->getJson(self::P.'/agora')->assertJsonPath('data.live', []);
        $this->getJson(self::P."/ao-vivo/{$id}")->assertJsonPath('data.status', 'no_signal')->assertJsonPath('data.live', false);
        $body = "#EXTM3U\n#EXTINF:4,\nb.ts\n";
        $svc->watch();
        $this->getJson(self::P.'/agora')->assertJsonPath('data.live.0.id', $id);
        // A fonte marcou o fim: encerra sozinha
        $body .= '#EXT-X-ENDLIST';
        $svc->watch();
        $this->assertSame('ended', TvStream::find($id)->status);
        $this->postJson(self::A."/transmissoes/{$id}/acao", ['action' => 'start'])->assertStatus(422);
    }

    public function test_ao_vivo_youtube_com_e_sem_chave(): void
    {
        $id = $this->stream($this->yt());
        $this->postJson(self::A."/transmissoes/{$id}/acao", ['action' => 'start'])->assertStatus(409)->assertJsonPath('error', 'needs_confirmation');
        $this->postJson(self::A."/transmissoes/{$id}/acao", ['action' => 'start', 'confirmed' => true])->assertOk()->assertJsonPath('data.signal', 'unchecked');
        $svc = app(ScheduleService::class);
        $svc->watch();
        $this->assertSame('live', TvStream::find($id)->status);
        Carbon::setTestNow(Carbon::parse('2027-01-04 10:01', 'America/Sao_Paulo')->utc());
        $svc->watch();
        $this->assertSame('ended', TvStream::find($id)->status);

        config(['services.youtube.key' => 'k']);
        $state = 'upcoming';
        Http::fake(['https://www.googleapis.com/youtube/v3/videos*' => function () use (&$state) {
            return Http::response(['items' => [['snippet' => ['liveBroadcastContent' => $state]]]]);
        }]);
        $id = $this->stream($this->yt(), ['starts_at' => '2027-01-04T11:00', 'ends_at' => null]);
        $this->postJson(self::A."/transmissoes/{$id}/acao", ['action' => 'start', 'confirmed' => true])->assertStatus(422);
        $state = 'live';
        $this->postJson(self::A."/transmissoes/{$id}/acao", ['action' => 'start'])->assertOk()->assertJsonPath('data.signal', 'ok');
        $this->postJson(self::A."/transmissoes/{$id}/acao", ['action' => 'stop'])->assertOk()->assertJsonPath('data.status', 'ended');
        $this->postJson(self::A.'/transmissoes', ['title' => 'X', 'url' => 'https://exemplo.com.br/a.mp4', 'rating' => 'L', 'owner_name' => 'TV', 'rights' => 'own', 'starts_at' => '2027-01-04T11:00'])->assertStatus(422);
    }

    public function test_audiencia_conta_uma_vez_e_pelo_relogio(): void
    {
        $p = $this->published();
        $e = $p->episodes()->first();
        $ua = ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Chrome/120 Mobile'];
        $open = fn () => $this->postJson(self::P.'/assistir', ['episode' => $e->id], $ua)->assertOk()->json('data.token');
        $t = $open();
        $beat = fn (string $t, int $w, int $pos) => $this->postJson(self::P."/assistir/{$t}", ['watched' => $w, 'position' => $pos, 'duration' => 600], $ua);
        // Diz que assistiu 600 s sem o tempo passar: nada de visualização
        $beat($t, 600, 600)->assertNoContent();
        $row = fn () => (array) DB::table('tv_metrics')->first();
        $this->assertSame([1, 0, 0], [(int) $row()['plays'], (int) $row()['views'], (int) $row()['completes']]);
        for ($i = 1; $i <= 12; $i++) {
            Carbon::setTestNow(now()->addSeconds(50));
            $beat($t, 50, $i * 50)->assertNoContent();
        }
        $this->assertSame([1, 1, 1, 'phone'], [(int) $row()['plays'], (int) $row()['views'], (int) $row()['completes'], $row()['device']]);
        // Recarregar não conta de novo
        $t2 = $open();
        Carbon::setTestNow(now()->addSeconds(40));
        $beat($t2, 40, 40);
        $this->assertSame([1, 1], [(int) $row()['plays'], (int) $row()['views']]);
        $this->assertStringNotContainsString('127.0.0.1', json_encode($row()));
        // Robô não conta
        $this->postJson(self::P.'/assistir', ['episode' => $e->id], ['User-Agent' => 'Googlebot/2.1'])->assertOk();
        $this->assertSame(1, (int) $row()['plays']);
        $this->postJson(self::P.'/visitas', ['canal' => 'cultura'], $ua)->assertNoContent();
        $this->postJson(self::P.'/visitas', ['canal' => 'cultura'], $ua)->assertNoContent();

        Sanctum::actingAs($this->editor);
        $r = $this->getJson(self::A.'/audiencia?dias=7')->assertOk()->assertJsonPath('data.totals.views', 1)->assertJsonPath('data.programs.0.title', $p->title)->assertJsonPath('data.devices.0.device', 'phone')->assertJsonPath('data.categories.0.visits', 1);
        $this->assertCount(7, $r->json('data.series'));
        $this->get(self::A.'/audiencia.csv')->assertOk();
        ProgramService::forgetCache();
        $this->assertSame($p->slug, collect($this->getJson(self::P.'/inicio')->json('data.blocks'))->firstWhere('type', 'popular')['programs'][0]['slug']);
        $this->postJson(self::P.'/assistir/'.str_repeat('x', 40), ['watched' => 1, 'position' => 1])->assertStatus(410);
    }

    public function test_minha_tv_so_da_pessoa(): void
    {
        $p = $this->published();
        $e = $p->episodes()->first();
        $u = User::factory()->create();
        Sanctum::actingAs($u);
        $this->putJson(self::P.'/minha-tv/historico', ['episode' => $e->id, 'position' => 120, 'duration' => 600])->assertNoContent();
        $this->putJson(self::P."/minha-tv/lista/{$p->slug}")->assertNoContent();
        $this->putJson(self::P."/minha-tv/lista/{$p->slug}")->assertNoContent();
        $this->getJson(self::P.'/minha-tv')->assertJsonPath('data.history.0.position', 120)->assertJsonPath('data.history.0.program.slug', $p->slug)->assertJsonCount(1, 'data.list');
        Sanctum::actingAs($this->collab);
        $this->getJson(self::P.'/minha-tv')->assertJsonPath('data.history', [])->assertJsonPath('data.list', []);
        $this->getJson(self::P."/cartoes?episodios={$e->id},999&programas={$p->slug}")->assertOk()->assertJsonCount(1, 'data.episodes')->assertJsonCount(1, 'data.programs');
        app(TvPrivacy::class)->forget($u);
        $this->assertDatabaseCount('tv_history', 0);
        $this->assertDatabaseCount('tv_watchlist', 0);
    }

    public function test_denuncia_e_pedido_de_remocao(): void
    {
        $p = $this->published();
        $body = ['kind' => 'removal', 'reason' => 'copyright', 'program' => $p->slug];
        $this->postJson(self::P.'/denuncias', $body)->assertStatus(422);
        $this->postJson(self::P.'/denuncias', $body + ['note' => 'A música é minha.', 'contact' => 'autora@exemplo.com'])->assertCreated();
        $this->assertStringNotContainsString('autora@', (string) DB::table('tv_reports')->value('contact'));
        $mod = User::factory()->withRole('moderator')->create();
        Sanctum::actingAs($mod);
        $id = $this->getJson(self::A.'/denuncias')->assertOk()->assertJsonPath('data.0.contact', 'autora@exemplo.com')->assertJsonPath('data.0.rights.owner', 'Banda da Rua')->json('data.0.id');
        $this->getJson(self::A.'/programas')->assertForbidden();
        $this->postJson(self::A."/denuncias/{$id}", ['accept' => true, 'note' => 'Procede'])->assertOk();
        $this->getJson(self::P."/programas/{$p->slug}")->assertNotFound();
        $this->assertSame('accepted', TvReport::find($id)->status);
        $this->assertTrue(AuditLog::where('action', 'tv.report_accepted')->where('user_id', $mod->id)->exists());
    }

    public function test_equipe_e_acesso(): void
    {
        $this->getJson(self::A)->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson(self::A)->assertForbidden();
        $this->getJson(self::A.'/programas')->assertForbidden();
        Sanctum::actingAs($this->editor);
        $this->getJson(self::A)->assertOk()->assertJsonPath('data.perms', ['content', 'schedule', 'stats', 'publish']);
        foreach (['/transmissoes', '/canais', '/banners', '/configuracoes', '/equipe', '/auditoria', '/denuncias'] as $path) {
            $this->getJson(self::A.$path)->assertForbidden();
        }
        Sanctum::actingAs($this->boss);
        $u = User::factory()->create(['email' => 'nova@tv.test']);
        $this->postJson(self::A.'/equipe', ['email' => 'NOVA@tv.test', 'role' => 'tv_contributor'])->assertCreated();
        $this->postJson(self::A.'/equipe', ['email' => 'nova@tv.test', 'role' => 'tv_editor'])->assertCreated();
        $this->assertSame(['tv_editor'], $u->fresh()->roles->pluck('slug')->all());
        $this->postJson(self::A.'/equipe', ['email' => 'nova@tv.test', 'role' => 'super_admin'])->assertStatus(422);
        $this->deleteJson(self::A."/equipe/{$u->id}")->assertOk();
        $this->assertCount(0, $u->fresh()->roles);
        $this->getJson(self::A.'/auditoria')->assertOk()->assertJsonPath('data.0.action', 'member_removed');
        $this->getJson(self::A.'/blocos')->assertOk();
        $this->getJson(self::A.'/pessoas')->assertOk();
    }

    public function test_aplicativo_de_televisao_so_recebe_o_que_toca_nele(): void
    {
        $yt = $this->published(['title' => 'Só no YouTube']);
        $file = $this->published(['title' => 'Em arquivo']);
        $file->episodes()->first()->media->update(['provider' => 'mp4', 'ref' => 'https://videos.exemplo.com.br/a.mp4']);
        TvBanner::create(['title' => 'Destaque do YouTube', 'image_path' => 'tv/x.webp', 'program_id' => $yt->id, 'active' => true, 'position' => 1]);
        TvBanner::create(['title' => 'Destaque em arquivo', 'image_path' => 'tv/y.webp', 'program_id' => $file->id, 'active' => true, 'position' => 2]);
        ProgramService::forgetCache();
        $q = '?aparelho=roku';

        $titles = fn (string $url) => collect($this->getJson(self::P.$url)->assertOk()->json('data.programs'))->pluck('title')->sort()->values()->all();
        $this->assertSame(['Em arquivo', 'Só no YouTube'], $titles('/canais/cultura'));
        $this->assertSame(['Em arquivo'], $titles('/canais/cultura'.$q));

        // Site e televisão não dividem o cache do início
        $hero = fn (string $x) => collect($this->getJson(self::P.'/inicio'.$x)->assertOk()->json('data.blocks'))->firstWhere('type', 'hero')['banners'];
        $this->assertCount(2, $hero(''));
        $this->assertSame(['Destaque em arquivo'], array_column($hero($q), 'title'));
        $this->assertCount(2, $hero(''));

        $this->getJson(self::P."/programas/{$yt->slug}{$q}")->assertNotFound();
        $this->getJson(self::P."/programas/{$yt->slug}")->assertOk();
        $e = $yt->episodes()->value('id');
        $this->postJson(self::P."/assistir{$q}", ['episode' => $e])->assertNotFound();
        $this->postJson(self::P.'/assistir', ['episode' => $e])->assertOk();
        $this->postJson(self::P."/assistir{$q}", ['episode' => $file->episodes()->value('id')])->assertOk()->assertJsonPath('data.provider', 'mp4');

        // A grade mostra tudo com a hora da emissora, mas só abre o que toca
        Sanctum::actingAs($this->boss);
        foreach ([[$yt, '20:00'], [$file, '21:00']] as [$p, $h]) {
            $this->postJson(self::A.'/grade', ['program_id' => $p->id, 'starts_at' => "2027-01-04T{$h}", 'minutes' => 30])->assertCreated();
        }
        $g = $this->getJson(self::P."/programacao{$q}&de=2027-01-04")->assertOk()->json('data');
        $this->assertSame([['20:00', null], ['21:00', $file->slug]], array_map(fn ($x) => [$x['time'], $x['program']], $g));

        TvStream::create(['title' => 'Live no YouTube', 'provider' => 'youtube', 'ref' => 'aaaaaaaaaaa', 'status' => 'live', 'signal' => 'ok', 'starts_at' => now(), 'live_at' => now(), 'rating' => 'L', 'owner_name' => 'TV', 'rights' => 'own']);
        ProgramService::forgetCache();
        $this->assertCount(1, $this->getJson(self::P.'/agora')->json('data.live'));
        $this->assertCount(0, $this->getJson(self::P."/agora{$q}")->json('data.live'));
    }

    private function videoService(): void
    {
        config(['services.bunny_stream' => ['library_id' => '77', 'api_key' => 'chave-da-biblioteca', 'read_key' => 'chave-de-leitura', 'cdn_host' => 'vz-abc.b-cdn.net']]);
    }

    /** Serviço de vídeo simulado: $video é o que a consulta devolve; null = não existe mais. */
    private function fakeVideo(?array &$video): void
    {
        Http::fake(function ($q) use (&$video) {
            $this->assertStringStartsWith('https://video.bunnycdn.com/library/77/videos', $q->url());
            $this->assertSame(['chave-da-biblioteca'], $q->header('AccessKey'));

            return match ($q->method()) {
                'POST' => Http::response(['guid' => self::GUID]), 'DELETE' => Http::response(['success' => true]), default => $video === null ? Http::response([], 404) : Http::response($video)
            };
        });
    }

    private const GUID = '0a1b2c3d-1111-2222-3333-444455556666';

    public function test_envio_de_arquivo_vai_ao_servico_e_so_publica_pronto(): void
    {
        // Sem as chaves, o envio fica desligado
        Sanctum::actingAs($this->boss);
        $this->getJson(self::A)->assertJsonPath('data.upload', null);
        $this->postJson(self::A.'/envios', ['name' => 'show.mp4', 'size' => 1000])->assertForbidden();

        $this->videoService();
        $video = ['status' => 0, 'encodeProgress' => 0, 'length' => 0];
        $this->fakeVideo($video);
        $this->getJson(self::A)->assertJsonPath('data.upload.max_gb', 10);
        $this->postJson(self::A.'/envios', ['name' => 'planilha.xlsx', 'size' => 1000])->assertStatus(422)->assertJsonPath('error', 'invalid_file');
        $this->postJson(self::A.'/envios', ['name' => 'show.mp4', 'size' => 11 * 1024 ** 3])->assertStatus(422)->assertJsonPath('error', 'file_too_big');

        $r = $this->postJson(self::A.'/envios', ['name' => 'Show na praça.MP4', 'size' => 5000])->assertCreated();
        $id = $r->json('data.id');
        $url = 'https://vz-abc.b-cdn.net/'.self::GUID.'/playlist.m3u8';
        $r->assertJsonPath('data.title', 'Show na praça')->assertJsonPath('data.url', $url)->assertJsonPath('ticket.endpoint', 'https://video.bunnycdn.com/tusupload');
        $h = $r->json('ticket.headers');
        $exp = now()->addDay()->getTimestamp();
        $this->assertSame(['AuthorizationSignature' => hash('sha256', '77chave-da-biblioteca'.$exp.self::GUID), 'AuthorizationExpire' => (string) $exp, 'LibraryId' => '77', 'VideoId' => self::GUID], $h);
        $this->assertStringNotContainsString('chave-da-biblioteca', $r->getContent());

        // Endereço do serviço que não foi enviado por aqui não entra
        $this->postJson(self::A.'/programas', $this->fields(['video_url' => str_replace('0a1b', 'ffff', $url)]))->assertStatus(422)->assertJsonPath('error', 'unknown_upload');
        $p = $this->postJson(self::A.'/programas', $this->fields(['video_url' => $url, 'duration' => null]))->assertCreated()->json('data.id');
        TvProgram::find($p)->update(['cover_path' => 'tv/capa.webp']);
        $publish = fn () => $this->postJson(self::A."/programas/{$p}/acao", ['action' => 'publish']);
        $this->assertStringContainsString('terminar de ser preparado', $publish()->assertStatus(422)->json('message'));

        $video = ['status' => 3, 'encodeProgress' => 40, 'length' => 0];
        $this->getJson(self::A."/envios/{$id}")->assertOk()->assertJsonPath('data.status', 'processing')->assertJsonPath('data.progress', 40);
        $video = ['status' => 4, 'encodeProgress' => 100, 'length' => 754, 'storageSize' => 9000];
        $this->getJson(self::A."/envios/{$id}")->assertJsonPath('data.status', 'ready')->assertJsonPath('data.duration', 754);
        $this->assertSame(754, TvMedia::where('ref', $url)->value('duration_seconds'));
        $publish()->assertOk()->assertJsonPath('data.status', 'published');
        $this->postJson(self::P.'/assistir?aparelho=roku', ['episode' => TvProgram::find($p)->episodes()->value('id')])->assertOk()->assertJsonPath('data.provider', 'hls')->assertJsonPath('data.ref', $url);

        // Em uso não apaga; depois de tirar do programa, sai do serviço também
        $this->getJson(self::A.'/envios')->assertJsonPath('data.0.used_in', 'Show da Quebrada')->assertJsonPath('meta.stored_bytes', 9000);
        $this->deleteJson(self::A."/envios/{$id}")->assertStatus(409);
        $this->deleteJson(self::A."/programas/{$p}")->assertSuccessful();
        $this->deleteJson(self::A."/envios/{$id}")->assertNoContent();
        Http::assertSent(fn ($q) => $q->method() === 'DELETE' && str_ends_with($q->url(), self::GUID));
        $this->assertDatabaseCount('tv_uploads', 0);
    }

    public function test_aviso_do_servico_de_video_so_com_assinatura_e_varredura(): void
    {
        $this->videoService();
        $video = ['status' => 2, 'encodeProgress' => 10];
        $this->fakeVideo($video);
        Sanctum::actingAs($this->boss);
        $id = $this->postJson(self::A.'/envios', ['name' => 'a.mov', 'size' => 10])->assertCreated()->json('data.id');
        $body = json_encode(['VideoLibraryId' => 77, 'VideoGuid' => self::GUID, 'Status' => 3]);
        $send = fn (string $b, string $sig, string $v = 'v1') => $this->call('POST', self::P.'/envios/aviso', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_BUNNYSTREAM_SIGNATURE' => $sig, 'HTTP_X_BUNNYSTREAM_SIGNATURE_VERSION' => $v, 'HTTP_X_BUNNYSTREAM_SIGNATURE_ALGORITHM' => 'hmac-sha256'], $b);
        $sig = hash_hmac('sha256', $body, 'chave-de-leitura');
        $send($body, 'errada')->assertUnauthorized();
        $send($body.' ', $sig)->assertUnauthorized();
        $send($body, $sig, 'v2')->assertUnauthorized();
        // O aviso diz "pronto", mas vale o que o serviço responde
        $send($body, $sig)->assertNoContent();
        $this->assertDatabaseHas('tv_uploads', ['id' => $id, 'status' => 'processing']);
        $video = ['status' => 4, 'length' => 30];
        app(UploadService::class)->sweep();
        $this->assertDatabaseHas('tv_uploads', ['id' => $id, 'status' => 'ready', 'progress' => 100]);

        // Envio abandonado há dois dias é apagado do serviço
        TvUpload::whereKey($id)->update(['status' => 'uploading', 'created_at' => now()->subDays(3)]);
        $video = ['status' => 0];
        app(UploadService::class)->sweep();
        $this->assertDatabaseHas('tv_uploads', ['id' => $id, 'status' => 'failed']);
        Http::assertSent(fn ($q) => $q->method() === 'DELETE');
    }

    public function test_envio_por_colaborador_e_chaves_do_servico(): void
    {
        $this->videoService();
        $video = ['status' => 0];
        $this->fakeVideo($video);
        Sanctum::actingAs($this->boss);
        $mine = $this->postJson(self::A.'/envios', ['name' => 'a.mp4', 'size' => 10])->json('data.id');
        Sanctum::actingAs($this->collab);
        $this->getJson(self::A)->assertJsonPath('data.upload', null);
        $this->postJson(self::A.'/envios', ['name' => 'b.mp4', 'size' => 10])->assertForbidden();
        $this->getJson(self::A."/envios/{$mine}")->assertNotFound();
        $this->deleteJson(self::A."/envios/{$mine}")->assertNotFound();
        $this->getJson(self::A.'/envios')->assertOk()->assertJsonPath('meta.total', 0);
        TvSettings::save(['contributors_upload' => true]);
        $this->getJson(self::A)->assertJsonPath('data.upload.max_gb', 10);

        Sanctum::actingAs($this->editor);
        $this->getJson(self::A.'/servico-de-video')->assertForbidden();
        $this->putJson(self::A.'/servico-de-video', ['values' => []])->assertForbidden();
        Sanctum::actingAs($this->boss);
        $this->putJson(self::A.'/servico-de-video', ['values' => ['tv_bunny_library_id' => 'abc']])->assertStatus(422);
        $r = $this->putJson(self::A.'/servico-de-video', ['values' => ['tv_bunny_library_id' => '123', 'tv_bunny_cdn_host' => 'https://VZ-novo.b-cdn.net/', 'tv_bunny_api_key' => '11111111-2222-3333-4444-5555-secreta9']])->assertOk();
        $this->assertStringNotContainsString('5555-secreta9', $r->getContent());
        $this->assertSame('vz-novo.b-cdn.net', config('services.bunny_stream.cdn_host'));
        $this->assertStringEndsWith('/api/v1/tv/envios/aviso', $r->json('data.notice_url'));
        $this->putJson(self::A.'/servico-de-video', ['values' => [], 'clear' => ['tv_bunny_library_id', 'tv_bunny_cdn_host', 'tv_bunny_api_key']])->assertOk();
    }

    public function test_previa_de_link_e_sitemap(): void
    {
        $p = $this->published(['title' => 'Show <b>da</b> "Rua"']);
        $h = $this->get(self::P."/og/programa/{$p->slug}")->assertOk();
        $h->assertSee('VideoObject', false)->assertSee('https://tv.exemplo.com.br/programa/'.$p->slug, false)->assertDontSee('<b>da', false);
        $this->get(self::P.'/og/canal/cultura')->assertOk()->assertSee($p->slug, false);
        $this->get(self::P.'/og/programa/nao-ha')->assertNotFound();
        $this->get(self::P.'/sitemap.xml')->assertOk()->assertSee("/programa/{$p->slug}", false)->assertSee('/gastronomia', false);
        $this->assertSame(1, TvMedia::count());
        $this->assertSame(0, TvBanner::count() + TvEpisode::onlyTrashed()->count());
    }
}
