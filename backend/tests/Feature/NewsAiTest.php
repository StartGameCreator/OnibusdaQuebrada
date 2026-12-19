<?php

namespace Tests\Feature;

use App\Domains\AI\Models\AiCredential;
use App\Domains\AI\Models\AiRequest;
use App\Domains\Identity\Models\User;
use App\Domains\News\Models\NewsArticle;
use App\Domains\News\Models\NewsCategory;
use Database\Seeders\NewsCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NewsAiTest extends TestCase
{
    use RefreshDatabase;

    private User $reporter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(NewsCategorySeeder::class);
        config([
            'services.google.client_id' => 'cliente-teste.apps.googleusercontent.com',
            'services.google.client_secret' => 'segredo-teste',
            'services.gemini.model' => 'gemini-3.7-flash',
            'services.gemini.daily_limit' => 3,
        ]);
        $this->reporter = User::factory()->withRole('news_reporter')->create(['email' => 'reporter@exemplo.com']);
    }

    private function idToken(string $email): string
    {
        $b = fn (array $a) => rtrim(strtr(base64_encode(json_encode($a)), '+/', '-_'), '=');

        return $b(['alg' => 'RS256']).'.'.$b(['email' => $email, 'email_verified' => true]).'.assinatura';
    }

    private function geminiResponse(string $text, bool $grounded = false): array
    {
        $cand = ['content' => ['parts' => [['text' => $text]]], 'finishReason' => 'STOP'];
        if ($grounded) {
            $cand['groundingMetadata'] = [
                'webSearchQueries' => ['nova linha ônibus ceilândia'],
                'groundingChunks' => [['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/abc', 'title' => 'agenciabrasilia.df.gov.br']]],
                'searchEntryPoint' => ['renderedContent' => '<div class="sugestoes">busca</div>'],
            ];
        }

        return ['candidates' => [$cand], 'usageMetadata' => ['promptTokenCount' => 120, 'candidatesTokenCount' => 340]];
    }

    public function test_google_connection_requires_same_account_as_panel_login(): void
    {
        Sanctum::actingAs($this->reporter);
        $url = $this->postJson('/api/v1/admin/ai/google/connect')->assertOk()->json('data.url');
        $this->assertStringContainsString('access_type=offline', $url);
        $this->assertStringContainsString('generative-language.retriever', urldecode($url));
        $this->assertStringContainsString('login_hint=reporter%40exemplo.com', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $q);

        $scope = 'openid email '.implode(' ', config('services.gemini.oauth_scopes'));
        Http::fake(['oauth2.googleapis.com/token' => Http::sequence()
            // 1ª tentativa: conta Google diferente da do login
            ->push(['access_token' => 'ya29.x', 'refresh_token' => '1//r', 'expires_in' => 3600, 'scope' => $scope, 'id_token' => $this->idToken('outra@exemplo.com')])
            // 2ª tentativa: mesma conta (e-mail com maiúsculas diferentes)
            ->push(['access_token' => 'ya29.y', 'refresh_token' => '1//r2', 'expires_in' => 3600, 'scope' => $scope, 'id_token' => $this->idToken('Reporter@Exemplo.com')]),
        ]);

        $this->get('/api/v1/ai/google/callback?state='.$q['state'].'&code=abc')->assertRedirectContains('gemini=conta_diferente');
        $this->assertSame(0, AiCredential::count());

        // State é de uso único
        $this->get('/api/v1/ai/google/callback?state='.$q['state'].'&code=abc')->assertRedirectContains('gemini=expirado');

        $url = $this->postJson('/api/v1/admin/ai/google/connect')->json('data.url');
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        $this->get('/api/v1/ai/google/callback?state='.$q['state'].'&code=abc')->assertRedirectContains('gemini=conectado');
        $cred = AiCredential::first();
        $this->assertSame('google_oauth', $cred->mode);
        $this->assertNotSame('1//r2', DB::table('ai_credentials')->value('refresh_token')); // criptografado no banco
        $this->getJson('/api/v1/admin/ai/status')->assertOk()->assertJsonPath('data.connected', true)->assertJsonMissingPath('data.refresh_token');
    }

    public function test_research_uses_bearer_token_google_search_and_returns_sources(): void
    {
        AiCredential::create(['user_id' => $this->reporter->id, 'mode' => 'google_oauth', 'google_email' => 'reporter@exemplo.com', 'refresh_token' => '1//r', 'access_token' => 'ya29.valido', 'access_expires_at' => now()->addHour()]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->geminiResponse("## Resumo\nNova linha.", true))]);

        Sanctum::actingAs($this->reporter);
        $res = $this->postJson('/api/v1/admin/ai/research', ['topic' => 'Nova linha de ônibus em Ceilândia'])->assertOk();
        $res->assertJsonPath('data.sources.0.title', 'agenciabrasilia.df.gov.br')
            ->assertJsonPath('data.queries.0', 'nova linha ônibus ceilândia')
            ->assertJsonPath('data.search_widget', '<div class="sugestoes">busca</div>');

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'models/gemini-3.7-flash:generateContent')
            && $r->hasHeader('Authorization', 'Bearer ya29.valido')
            && isset($r->data()['tools'][0]['google_search'])
            && str_contains($r->data()['systemInstruction']['parts'][0]['text'], 'Nunca invente'));
        $this->assertDatabaseHas('ai_requests', ['user_id' => $this->reporter->id, 'action' => 'research', 'grounded' => true, 'prompt_tokens' => 120]);
    }

    public function test_expired_token_is_refreshed(): void
    {
        AiCredential::create(['user_id' => $this->reporter->id, 'mode' => 'google_oauth', 'refresh_token' => '1//r', 'access_token' => 'velho', 'access_expires_at' => now()->subMinute()]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'novo', 'expires_in' => 3600]),
            'generativelanguage.googleapis.com/*' => Http::response($this->geminiResponse(json_encode(['titles' => ['T1'], 'subtitles' => ['S1']]))),
        ]);
        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/v1/admin/ai/headlines', ['title' => 'x', 'body' => str_repeat('Texto da matéria. ', 10)])->assertOk()->assertJsonPath('data.titles.0', 'T1');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'generateContent') && $r->hasHeader('Authorization', 'Bearer novo'));
    }

    public function test_draft_with_personal_api_key_marks_article_as_ai_assisted(): void
    {
        AiCredential::create(['user_id' => $this->reporter->id, 'mode' => 'api_key', 'api_key' => 'AIzaChaveDoJornalista1234567890']);
        $article = NewsArticle::create([
            'slug' => 'rascunho', 'title' => 'Rascunho de teste com título', 'body' => str_repeat('Texto. ', 20),
            'news_category_id' => NewsCategory::first()->id, 'author_id' => $this->reporter->id, 'status' => 'draft',
        ]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->geminiResponse(json_encode([
            'title' => 'Nova linha liga Ceilândia ao Plano', 'subtitle' => 'Linha fina', 'body' => 'Texto <script>x</script> [VERIFICAR: horário]', 'tags' => ['Ônibus', 'Ceilândia'],
        ])))]);

        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/v1/admin/ai/draft', ['topic' => 'Nova linha em Ceilândia', 'briefing' => 'Briefing', 'article_id' => $article->id])->assertOk()
            ->assertJsonPath('data.title', 'Nova linha liga Ceilândia ao Plano')
            ->assertJsonPath('data.tags.0', 'ônibus');
        $this->assertTrue($article->fresh()->ai_assisted);
        Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('x-goog-api-key', 'AIzaChaveDoJornalista1234567890') && $r->data()['generationConfig']['responseMimeType'] === 'application/json');
    }

    public function test_permissions_and_daily_limit(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->getJson('/api/v1/admin/ai/status')->assertForbidden();

        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/v1/admin/ai/review', ['body' => str_repeat('Texto da matéria. ', 10)])->assertStatus(409)->assertJsonPath('error', 'gemini_not_connected');

        AiCredential::create(['user_id' => $this->reporter->id, 'mode' => 'api_key', 'api_key' => 'AIzaChaveDoJornalista1234567890']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response($this->geminiResponse(json_encode(['revised_body' => 'Ok', 'notes' => []])))]);
        foreach (range(1, 3) as $i) {
            $this->postJson('/api/v1/admin/ai/review', ['body' => str_repeat('Texto da matéria. ', 10)])->assertOk();
        }
        $this->postJson('/api/v1/admin/ai/review', ['body' => str_repeat('Texto da matéria. ', 10)])->assertStatus(429)->assertJsonPath('error', 'daily_limit');
        $this->assertSame(3, AiRequest::where('status', 'ok')->count());
    }
}
