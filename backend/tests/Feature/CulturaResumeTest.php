<?php

namespace Tests\Feature;

use App\Domains\Culture\Models\CultureCredential;
use App\Domains\Culture\Og\OgCardRenderer;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Currículo estilo LinkedIn (formação, certificados, prêmios, atividades) e prévia para Facebook/WhatsApp. */
class CulturaResumeTest extends TestCase
{
    use RefreshDatabase;

    private int $bsb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('public');
        Storage::fake('local');
        config(['onibus.realestate.photo_disk' => 'public', 'onibus.cultura_frontend_url' => 'https://cultura.daquebrada.app.br']);
        $this->bsb = Municipality::where('slug', 'brasilia-df')->value('id');
    }

    private function artist(): User
    {
        $u = User::factory()->withRole('passenger')->create();
        Sanctum::actingAs($u);
        $this->putJson('/api/v1/cultura/me/member', ['display_name' => 'Dani', 'age_band' => '18+', 'municipality_id' => $this->bsb, 'accept_terms' => true])->assertOk();
        $this->putJson('/api/v1/cultura/me/profile', ['kind' => 'band', 'name' => 'Banda Ácida da Ceilândia', 'headline' => 'Rap e rock da quebrada', 'municipality_id' => $this->bsb, 'available_for_hire' => true, 'fee_from_cents' => 150000])->assertOk();

        return $u;
    }

    public function test_credentials_and_activities_like_linkedin(): void
    {
        $this->artist();
        $diploma = $this->postJson('/api/v1/cultura/me/credentials', ['type' => 'diploma', 'title' => 'Licenciatura em Música', 'issuer' => 'Universidade de Brasília', 'level' => 'Licenciatura', 'year' => 2019, 'url' => 'https://www.unb.br/validar'])
            ->assertStatus(422)->assertJsonPath('error', 'url_not_allowed');   // unb.br não está na lista oficial: usar código ou foto
        $diploma = $this->postJson('/api/v1/cultura/me/credentials', ['type' => 'diploma', 'title' => 'Licenciatura em Música', 'issuer' => 'Universidade de Brasília', 'level' => 'Licenciatura', 'year' => 2019, 'credential_code' => 'UNB-123'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/cultura/me/credentials', ['type' => 'award', 'title' => '1º lugar no Festival de Música', 'issuer' => 'Secretaria de Cultura', 'year' => 2023, 'url' => 'https://www.cultura.df.gov.br/resultado'])->assertCreated()->assertJsonPath('data.type_label', 'Prêmio');
        $this->postJson('/api/v1/cultura/me/credentials', ['type' => 'grant', 'title' => 'PNAB 2024: circulação', 'year' => 2024, 'url' => 'https://youtube.com/watch?v=dQw4w9WgXcQ'])->assertCreated();
        $this->postJson('/api/v1/cultura/me/credentials', ['type' => 'certificate', 'title' => 'Produção cultural', 'description' => 'veja em https://golpe.com/x'])->assertStatus(422)->assertJsonPath('error', 'link_in_text');
        $this->postJson('/api/v1/cultura/me/credentials', ['type' => 'course', 'title' => 'Oficina de captação', 'year' => 2099])->assertStatus(422);

        $this->postJson('/api/v1/cultura/me/activities', ['kind' => 'show', 'title' => 'Circulação PNAB', 'role' => 'Vocalista', 'start_year' => 2024, 'start_month' => 3, 'end_year' => 2024, 'end_month' => 1])->assertStatus(422)->assertJsonPath('error', 'invalid_period');
        $this->postJson('/api/v1/cultura/me/activities', ['kind' => 'collective', 'title' => 'Coletivo Sol Nascente', 'role' => 'Produção', 'start_year' => 2018, 'current' => true, 'end_year' => 2020, 'municipality_id' => $this->bsb])->assertCreated()->assertJsonPath('data.end_year', null);
        $this->postJson('/api/v1/cultura/me/activities', ['kind' => 'festival', 'title' => 'Festival Latinidades', 'start_year' => 2022, 'start_month' => 7, 'end_year' => 2022])->assertCreated();

        // Equipe confere o diploma; editar o que foi conferido tira o selo
        Sanctum::actingAs(User::factory()->withRole('culture_advisor')->create());
        $this->postJson("/api/v1/admin/cultura/credentials/{$diploma}/verify", ['verified' => true])->assertOk()->assertJsonPath('data.verified', true);
        $owner = User::find(CultureCredential::find($diploma)->profile->user_id);
        Sanctum::actingAs($owner);
        $this->putJson("/api/v1/cultura/me/credentials/{$diploma}", ['type' => 'diploma', 'title' => 'Licenciatura em Música', 'issuer' => 'Universidade de Brasília', 'level' => 'Licenciatura', 'year' => 2019, 'credential_code' => 'UNB-123', 'description' => 'Ênfase em canto'])->assertJsonPath('data.verified', true);
        $this->putJson("/api/v1/cultura/me/credentials/{$diploma}", ['type' => 'diploma', 'title' => 'Mestrado em Música', 'issuer' => 'Universidade de Brasília', 'year' => 2019])->assertJsonPath('data.verified', false);

        $a = $this->getJson('/api/v1/cultura/artists/banda-acida-da-ceilandia')->assertOk();
        $a->assertJsonPath('data.credentials.0.key', 'formacao')->assertJsonPath('data.credentials.0.items.0.title', 'Mestrado em Música')
            ->assertJsonPath('data.credentials.2.items.0.title', '1º lugar no Festival de Música')
            ->assertJsonPath('data.activities.0.title', 'Coletivo Sol Nascente')                 // atual vem primeiro
            ->assertJsonPath('data.resume_counts.awards', 1)->assertJsonPath('data.resume_counts.activities', 2)
            ->assertJsonPath('data.share.url', 'https://cultura.daquebrada.app.br/@banda-acida-da-ceilandia');

        // Outra pessoa não mexe no currículo alheio
        $other = User::factory()->withRole('passenger')->create();
        Sanctum::actingAs($other);
        $this->deleteJson("/api/v1/cultura/me/credentials/{$diploma}")->assertNotFound();
    }

    public function test_open_graph_for_facebook_and_whatsapp(): void
    {
        $this->artist();
        $this->postJson('/api/v1/cultura/me/credentials', ['type' => 'award', 'title' => 'Prêmio Hip-Hop DF', 'year' => 2023])->assertCreated();

        $html = $this->get('/api/v1/cultura/og/banda-acida-da-ceilandia')->assertOk()->assertHeader('Content-Type', 'text/html; charset=utf-8')->getContent();
        foreach (['og:type" content="profile"', 'og:title" content="Banda Ácida da Ceilândia · Banda"', 'og:url" content="https://cultura.daquebrada.app.br/@banda-acida-da-ceilandia"',
            'og:image:type" content="image/jpeg"', 'og:image:width" content="1200"', 'og:image:height" content="630"', 'twitter:card" content="summary_large_image"', '1 prêmio', 'Aceita convites para show'] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
        preg_match('/og:image" content="[^"]*\/(cultura\/og\/profile-\d+-\w+\.jpg)"/', $html, $m);
        $this->assertNotEmpty($m, 'og:image deve ser o cartão JPEG');
        $jpg = Storage::disk('public')->get($m[1]);
        [$w, $h, $type] = getimagesizefromstring($jpg);
        $this->assertSame([1200, 630, IMAGETYPE_JPEG], [$w, $h, $type]);
        $this->assertLessThan(300 * 1024, strlen($jpg));                                       // limite prático do WhatsApp

        // Mudou o currículo: arquivo novo (as redes buscam a imagem nova) e o antigo some
        $this->postJson('/api/v1/cultura/me/credentials', ['type' => 'award', 'title' => 'Prêmio Candango', 'year' => 2024])->assertCreated();
        $html2 = $this->get('/api/v1/cultura/og/banda-acida-da-ceilandia')->getContent();
        $this->assertStringContainsString('2 prêmios', $html2);
        $this->assertFalse(Storage::disk('public')->exists($m[1]));

        $this->get('/api/v1/cultura/og/nao-existe')->assertNotFound()->assertSee('og-image.png', false);
        $this->get('/api/v1/cultura/og/post/999999')->assertNotFound();
    }

    public function test_renderer_handles_long_names_and_emoji(): void
    {
        $r = new OgCardRenderer(resource_path('fonts'));
        $jpg = $r->profile(['name' => str_repeat('Maria Aparecida ', 8).'🎸', 'kicker' => 'Patrimônio Cultural Imaterial', 'subtitle' => 'Mestre(a) de cultura popular', 'location' => 'Valparaíso de Goiás - GO',
            'chips' => ['2 editais', '1 prêmio'], 'highlight' => null, 'verified' => false, 'host' => 'cultura.daquebrada.app.br', 'path' => '/@'.str_repeat('a', 80)]);
        $this->assertSame([1200, 630], array_slice(getimagesizefromstring($jpg), 0, 2));
        $this->assertSame('Banda', OgCardRenderer::safe('Banda 🎸'));
    }
}
