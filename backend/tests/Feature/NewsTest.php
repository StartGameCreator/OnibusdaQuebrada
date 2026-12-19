<?php

namespace Tests\Feature;

use App\Domains\Identity\Models\User;
use App\Domains\News\Models\NewsArticle;
use App\Domains\News\Models\NewsCategory;
use App\Domains\News\Services\NewsWorkflow;
use Database\Seeders\NewsCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NewsTest extends TestCase
{
    use RefreshDatabase;

    private User $reporter;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(NewsCategorySeeder::class);
        $this->reporter = User::factory()->withRole('news_reporter')->create(['name' => 'Repórter Teste']);
        $this->editor = User::factory()->withRole('news_editor')->create();
    }

    private function draft(): int
    {
        Sanctum::actingAs($this->reporter);

        return $this->postJson('/api/v1/admin/news/articles', [
            'title' => 'Nova linha liga Ceilândia ao Plano Piloto',
            'subtitle' => 'Mudança começa na segunda-feira',
            'body' => str_repeat('Texto da matéria com informações apuradas pela redação. ', 5)."\n\n<script>alert(1)</script>",
            'news_category_id' => NewsCategory::where('slug', 'mobilidade')->value('id'),
            'tags' => ['Ônibus', 'ceilândia'],
            'is_featured' => true, // repórter não pode destacar
        ])->assertCreated()->json('data.id');
    }

    public function test_reporter_writes_editor_publishes_and_public_sees_only_published(): void
    {
        $id = $this->draft();
        $a = NewsArticle::find($id);
        $this->assertFalse($a->is_featured);
        $this->assertStringNotContainsString('<script>', $a->body);
        $this->assertSame('nova-linha-liga-ceilandia-ao-plano-piloto', $a->slug);

        // Rascunho não aparece no site
        $this->getJson('/api/v1/news/articles/'.$a->slug)->assertNotFound();
        $this->getJson('/api/v1/news/home')->assertOk()->assertJsonCount(0, 'data.latest');

        $this->postJson("/api/v1/admin/news/articles/{$id}/submit")->assertOk()->assertJsonPath('data.status', 'review');
        // Repórter não publica
        $this->postJson("/api/v1/admin/news/articles/{$id}/publish")->assertForbidden();

        Sanctum::actingAs($this->editor);
        $this->postJson("/api/v1/admin/news/articles/{$id}/publish")->assertOk()->assertJsonPath('data.status', 'published');

        $this->app['auth']->forgetGuards();
        $res = $this->getJson('/api/v1/news/articles/'.$a->slug)->assertOk()
            ->assertJsonPath('data.byline', 'Repórter Teste')
            ->assertJsonPath('data.category.slug', 'mobilidade');
        $this->assertStringNotContainsString($this->reporter->email, $res->getContent());
        $this->getJson('/api/v1/news/articles?category=mobilidade')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/news/articles?q=Ceilândia')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/news/feed.xml')->assertOk()->assertSee('Nova linha liga', false);
        $og = $this->get('/api/v1/news/og/'.$a->slug)->assertOk();
        foreach (['og:locale" content="pt_BR"', 'og:type" content="article"', 'og:title', 'og:description', 'og:url', 'og:image" content="', 'og:image:width" content="1200"', 'twitter:card" content="summary_large_image"', 'article:published_time', 'article:section" content="Mobilidade"', 'article:tag" content="ônibus"'] as $tag) {
            $og->assertSee($tag, false);
        }
        // Sem capa, usa a imagem padrão do portal
        $og->assertSee('/og-image.png', false);
        $this->get('/api/v1/news/og/editoria/mobilidade')->assertOk()->assertSee('Mobilidade | Notícias da Quebrada', false);

        // Visualização conta uma vez por IP
        $this->postJson('/api/v1/news/articles/'.$a->slug.'/view')->assertOk();
        $this->postJson('/api/v1/news/articles/'.$a->slug.'/view')->assertOk();
        $this->assertSame(1, (int) DB::table('news_article_views')->sum('total'));
    }

    public function test_reporter_cannot_edit_published_article_and_slug_is_stable(): void
    {
        $id = $this->draft();
        $slug = NewsArticle::find($id)->slug;
        Sanctum::actingAs($this->editor);
        $this->postJson("/api/v1/admin/news/articles/{$id}/publish")->assertOk();

        Sanctum::actingAs($this->reporter);
        $this->putJson("/api/v1/admin/news/articles/{$id}", ['title' => 'Título alterado depois de publicado'])->assertForbidden();

        Sanctum::actingAs($this->editor);
        $this->putJson("/api/v1/admin/news/articles/{$id}", ['title' => 'Título corrigido pelo editor', 'correction_note' => 'O horário informado estava errado.'])->assertOk();
        $a = NewsArticle::find($id);
        $this->assertSame($slug, $a->slug);
        $this->assertNotNull($a->corrected_at);
        $this->getJson('/api/v1/news/articles/'.$slug)->assertJsonPath('data.correction.note', 'O horário informado estava errado.');

        // Publicada não pode ser excluída, só arquivada
        $this->deleteJson("/api/v1/admin/news/articles/{$id}")->assertStatus(422);
        $this->postJson("/api/v1/admin/news/articles/{$id}/unpublish", ['to' => 'archived'])->assertOk();
        $this->getJson('/api/v1/news/articles/'.$slug)->assertNotFound();
    }

    public function test_scheduled_article_goes_live_on_time(): void
    {
        $id = $this->draft();
        Sanctum::actingAs($this->editor);
        $this->postJson("/api/v1/admin/news/articles/{$id}/publish", ['at' => now()->addHour()->toIso8601String()])->assertJsonPath('data.status', 'scheduled');
        $slug = NewsArticle::find($id)->slug;
        $this->getJson('/api/v1/news/articles/'.$slug)->assertNotFound();

        $this->travel(61)->minutes();
        app(NewsWorkflow::class)->tick();
        $this->getJson('/api/v1/news/articles/'.$slug)->assertOk();
    }

    public function test_reader_tip_is_private_to_newsroom(): void
    {
        $reader = User::factory()->withRole('passenger')->create();
        $this->postJson('/api/v1/news/tips', ['title' => 'Buraco na via'])->assertUnauthorized();

        Sanctum::actingAs($reader);
        $this->postJson('/api/v1/news/tips', [
            'title' => 'Ponto de ônibus sem cobertura há meses',
            'body' => 'O ponto da quadra 12 está sem cobertura e os passageiros ficam na chuva todos os dias.',
            'contact_allowed' => false,
        ])->assertCreated();
        $this->getJson('/api/v1/admin/news/tips')->assertForbidden();

        Sanctum::actingAs($this->reporter);
        $this->getJson('/api/v1/admin/news/tips')->assertOk()
            ->assertJsonPath('data.0.reader.email', null)
            ->assertJsonPath('data.0.title', 'Ponto de ônibus sem cobertura há meses');
    }

    public function test_video_article_from_link_or_iframe_and_carousel(): void
    {
        Sanctum::actingAs($this->editor);
        $cat = NewsCategory::where('slug', 'cultura')->value('id');

        // Domínio fora da lista é recusado
        $this->postJson('/api/v1/admin/news/articles', ['title' => 'Vídeo de um site qualquer', 'format' => 'video', 'video' => 'https://evil.example/embed/x', 'news_category_id' => $cat])
            ->assertStatus(422)->assertJsonValidationErrors('video');

        // Código <iframe> do YouTube colado: guarda só o ID e monta o endereço seguro
        $id = $this->postJson('/api/v1/admin/news/articles', [
            'title' => 'Batalha de rima na praça do Setor O',
            'format' => 'video',
            'video' => '<iframe width="560" height="315" src="https://www.youtube.com/embed/dQw4w9WgXcQ?si=abc" onload="alert(1)"></iframe>',
            'body' => 'Assista à final.',
            'news_category_id' => $cat,
            'is_featured' => true,
            'carousel_order' => 1,
        ])->assertCreated()->assertJsonPath('data.video.provider', 'youtube')->json('data.id');
        $a = NewsArticle::find($id);
        $this->assertSame('dQw4w9WgXcQ', $a->video_ref);
        $this->assertStringNotContainsString('iframe', json_encode($a->getAttributes()));

        // Destaque sem capa é aceito porque o YouTube fornece miniatura
        $this->postJson("/api/v1/admin/news/articles/{$id}/publish")->assertOk();

        // Facebook (link de página) sem capa não pode ser destaque
        $fb = $this->postJson('/api/v1/admin/news/articles', [
            'title' => 'Transmissão da feira cultural', 'format' => 'video', 'is_featured' => true,
            'video' => 'https://www.facebook.com/prefeitura/videos/123456789/', 'news_category_id' => $cat,
        ])->assertCreated()->assertJsonPath('data.video.provider', 'facebook')->json('data.id');
        $this->postJson("/api/v1/admin/news/articles/{$fb}/publish")->assertStatus(422)->assertJsonPath('error', 'cover_required');

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/news/articles/'.$a->slug)->assertOk()
            ->assertJsonPath('data.format', 'video')
            ->assertJsonPath('data.video.embed_url', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0&modestbranding=1&playsinline=1')
            ->assertJsonPath('data.cover_url', 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg');
        $home = $this->getJson('/api/v1/news/home')->assertOk();
        $home->assertJsonPath('data.carousel.0.slug', $a->slug)->assertJsonPath('data.videos.0.slug', $a->slug);
        $this->getJson('/api/v1/news/articles?format=video')->assertJsonPath('meta.total', 1);
        $this->get('/api/v1/news/og/'.$a->slug)->assertSee('og:video" content="https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', false)
            ->assertSee('i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', false);
    }
}
