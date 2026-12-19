<?php

namespace Tests\Feature;

use App\Domains\Culture\Models\CultureNewsItem;
use App\Domains\Culture\Models\CultureNewsSource;
use App\Domains\Culture\Support\FeedParser;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/** Notícias da cultura por RSS (feeds simulados; nenhum site real é acessado). */
class CulturaNewsTest extends TestCase
{
    use RefreshDatabase;

    private const FEED = 'https://www.gov.br/cultura/rss-teste';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        config(['onibus.cultura.news.check_dns' => false]);
    }

    private function rss(array $items): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>MinC</title><link>https://www.gov.br/cultura</link>';
        foreach ($items as [$title, $link, $desc, $date]) {
            $xml .= "<item><title>{$title}</title><link>{$link}</link><guid>{$link}</guid><description><![CDATA[{$desc}]]></description><pubDate>{$date}</pubDate></item>";
        }

        return $xml.'</channel></rss>';
    }

    private function admin(): User
    {
        $u = User::factory()->withRole('culture_advisor')->create();
        Sanctum::actingAs($u);

        return $u;
    }

    public function test_parser_reads_rss_and_atom_and_refuses_doctype(): void
    {
        $rss = FeedParser::parse($this->rss([['Edital &amp; PNAB', 'https://www.gov.br/cultura/a', '<p>Texto <b>com</b> HTML</p>', 'Thu, 10 Dec 2026 14:00:00 -0300']]));
        $this->assertSame(['Edital & PNAB', 'Texto com HTML'], [$rss['items'][0]['title'], $rss['items'][0]['summary']]);
        $atom = FeedParser::parse('<feed xmlns="http://www.w3.org/2005/Atom"><title>Secult</title><entry><id>1</id><title>Festival</title><link rel="alternate" href="https://cultura.df.gov.br/n/1"/><updated>2026-12-01T12:00:00Z</updated></entry></feed>');
        $this->assertSame('https://cultura.df.gov.br/n/1', $atom['items'][0]['link']);
        $this->expectException(RuntimeException::class);
        FeedParser::parse('<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><rss><channel><item><title>&x;</title></item></channel></rss>');
    }

    public function test_only_official_https_feeds_and_only_staff(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->getJson('/api/v1/admin/cultura/news/sources')->assertForbidden();

        $this->admin();
        $base = ['name' => 'Fonte', 'scope' => 'federal'];
        $this->postJson('/api/v1/admin/cultura/news/sources', [...$base, 'feed_url' => 'http://www.gov.br/cultura/RSS'])->assertStatus(422)->assertJsonPath('error', 'feed_https');
        $this->postJson('/api/v1/admin/cultura/news/sources', [...$base, 'feed_url' => 'https://blogdacultura.com.br/feed'])->assertStatus(422)->assertJsonPath('error', 'feed_domain');
        $this->postJson('/api/v1/admin/cultura/news/sources', [...$base, 'feed_url' => 'https://gov.br.golpe.com/feed'])->assertStatus(422)->assertJsonPath('error', 'feed_domain');
        $this->postJson('/api/v1/admin/cultura/news/sources', [...$base, 'feed_url' => 'https://10.0.0.1/feed'])->assertStatus(422);
        $this->postJson('/api/v1/admin/cultura/news/sources', [...$base, 'feed_url' => 'https://www.gov.br:8443/feed'])->assertStatus(422);
        $this->postJson('/api/v1/admin/cultura/news/sources', ['name' => 'Secult', 'scope' => 'estadual', 'feed_url' => 'https://cultura.df.gov.br/feed'])->assertStatus(422);   // estadual pede UF
    }

    public function test_preview_then_save_fetches_filters_and_dedupes(): void
    {
        $now = now()->format(DATE_RSS);
        $first = $this->rss([['Edital da PNAB abre inscrições', 'https://www.gov.br/cultura/edital', 'Para agentes culturais', $now], ['Seleção de futebol vence', 'https://www.gov.br/esporte/x', 'Campeonato', $now], ['Link de fora', 'https://golpe.com/x', 'x', $now]]);
        Http::fake([self::FEED => Http::sequence()
            ->push($first)      // teste
            ->push($first)      // primeira leitura ao salvar
            ->push($this->rss([['Edital da PNAB abre inscrições', 'https://www.gov.br/cultura/edital', 'Para agentes culturais', $now], ['Edital da PNAB abre inscrições', 'https://www.gov.br/cultura/edital', 'dup', $now]]))
            ->push($this->rss([['Festival de quadrilhas', 'https://www.gov.br/cultura/quadrilha', 'Festas juninas', $now]])),
        ]);
        $this->admin();
        $this->postJson('/api/v1/admin/cultura/news/test', ['feed_url' => self::FEED, 'exclude_keywords' => 'futebol, campeonato'])->assertOk()
            ->assertJsonPath('data.count', 3)->assertJsonPath('data.items.0.kept', true)->assertJsonPath('data.items.1.kept', false)->assertJsonPath('data.items.2.kept', false);

        $id = $this->postJson('/api/v1/admin/cultura/news/sources', ['name' => 'Ministério da Cultura', 'scope' => 'federal', 'feed_url' => self::FEED, 'exclude_keywords' => 'futebol, campeonato'])
            ->assertCreated()->assertJsonPath('run.new', 1)->json('data.id');
        $this->assertSame(1, CultureNewsItem::count());

        $this->postJson("/api/v1/admin/cultura/news/sources/{$id}/fetch")->assertOk()->assertJsonPath('run.new', 0);   // mesma notícia não duplica
        $this->postJson("/api/v1/admin/cultura/news/sources/{$id}/fetch")->assertOk()->assertJsonPath('run.new', 1);
        $this->postJson('/api/v1/admin/cultura/news/sources', ['name' => 'Repetida', 'scope' => 'federal', 'feed_url' => self::FEED.'/'])->assertStatus(422)->assertJsonPath('error', 'feed_duplicate');

        $this->getJson('/api/v1/cultura/news')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.source.name', 'Ministério da Cultura');
        $this->getJson('/api/v1/cultura/news?q=quadrilha')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/cultura/news?uf=BA')->assertOk()->assertJsonPath('meta.total', 2);               // federal vale para todo estado
        $this->getJson('/api/v1/cultura/news/sources')->assertOk()->assertJsonPath('data.0.items', 2)->assertJsonMissingPath('data.0.feed_url');

        $item = CultureNewsItem::where('title', 'like', 'Festival%')->first();
        $this->postJson("/api/v1/admin/cultura/news/items/{$item->id}/hide", ['hidden' => true, 'reason' => 'fora do tema'])->assertOk();
        $this->getJson('/api/v1/cultura/news')->assertJsonPath('meta.total', 1);
        $this->get("/api/v1/cultura/news/{$item->id}/go")->assertNotFound();
        $visible = CultureNewsItem::where('status', 'visible')->first();
        $this->get("/api/v1/cultura/news/{$visible->id}/go")->assertRedirect('https://www.gov.br/cultura/edital');
    }

    public function test_failures_back_off_and_pause_and_keep_old_items(): void
    {
        config(['onibus.cultura.news.pause_after_failures' => 2]);
        Http::fake([self::FEED => Http::response('erro', 500)]);
        $s = CultureNewsSource::create(['name' => 'MinC', 'feed_url' => self::FEED, 'feed_hash' => hash('sha256', self::FEED), 'scope' => 'federal']);
        $this->artisan('cultura:news')->assertSuccessful();
        $s->refresh();
        $this->assertSame(['error', 1, true], [$s->status, $s->consecutive_failures, $s->is_active]);
        $this->assertTrue($s->next_fetch_at->gt(now()->addMinutes(29)));
        $this->travel(2)->days();
        $this->artisan('cultura:news')->assertSuccessful();
        $this->assertSame(['paused', false], [$s->fresh()->status, $s->fresh()->is_active]);
    }
}
