<?php

namespace Tests\Feature;

use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Database\Seeders\GambirasSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GambirasTest extends TestCase
{
    use RefreshDatabase;

    private int $bsb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(GambirasSeeder::class);
        Storage::fake('public');
        Storage::fake('local');
        $this->bsb = Municipality::where('slug', 'brasilia-df')->value('id');
    }

    private function cat(string $slug): int
    {
        return (int) DB::table('gambira_categories')->where('slug', $slug)->value('id');
    }

    private function member(string $name = 'Zé'): User
    {
        $u = User::factory()->withRole('passenger')->create();
        Sanctum::actingAs($u);
        $this->putJson('/api/v1/gambiras/me/profile', ['display_name' => $name, 'municipality_id' => $this->bsb, 'adult' => true, 'accept_terms' => true])->assertOk();
        DB::table('gambira_profiles')->where('user_id', $u->id)->update(['created_at' => now()->subMonth()]);

        return $u;
    }

    private function as(User $u): static
    {
        Sanctum::actingAs($u);

        return $this;
    }

    private function jpeg(): UploadedFile
    {
        $im = imagecreatetruecolor(900, 700);
        imagefilledrectangle($im, 0, 0, 900, 700, imagecolorallocate($im, 30, 140, 200));
        $p = tempnam(sys_get_temp_dir(), 'g').'.jpg';
        imagejpeg($im, $p, 90);

        return new UploadedFile($p, 'foto.jpg', 'image/jpeg', null, true);
    }

    private function listing(array $over = [], bool $publish = true): int
    {
        $id = $this->postJson('/api/v1/gambiras/me/listings', [
            'gambira_category_id' => $this->cat('games'), 'deal' => 'sale', 'title' => 'PS4 com dois controles', 'description' => 'Funcionando perfeitamente, acompanha cabo HDMI.',
            'price_cents' => 90000, 'accepts_trade' => true, 'trade_wishes' => 'Celular Android', 'condition' => 'good', 'delivery' => ['meet'],
            'municipality_id' => $this->bsb, 'neighborhood' => 'Ceilândia Norte', 'lat' => -15.81234, 'lng' => -48.10987, ...$over,
        ])->assertCreated()->json('data.id');
        if ($publish) {
            $this->post("/api/v1/gambiras/me/listings/$id/photos", ['photo' => $this->jpeg()], ['Accept' => 'application/json'])->assertCreated();
            $this->postJson("/api/v1/gambiras/me/listings/$id/publish")->assertOk();
        }

        return $id;
    }

    public function test_adults_only_and_vehicles_real_estate_and_prohibited_items_are_refused(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->putJson('/api/v1/gambiras/me/profile', ['display_name' => 'Menor'])->assertForbidden();

        $this->member();
        $base = ['gambira_category_id' => $this->cat('outros'), 'deal' => 'sale', 'description' => 'Descrição com detalhes suficientes.', 'price_cents' => 1000000, 'municipality_id' => $this->bsb];
        $this->postJson('/api/v1/gambiras/me/listings', [...$base, 'title' => 'Vendo Onix 2019 completo'])->assertStatus(422)->assertJsonPath('error', 'out_of_scope_vehicle');
        $this->postJson('/api/v1/gambiras/me/listings', [...$base, 'title' => 'Apartamento 2 quartos no Guará'])->assertStatus(422)->assertJsonPath('error', 'out_of_scope_realestate');
        $this->postJson('/api/v1/gambiras/me/listings', [...$base, 'title' => 'Tênis réplica primeira linha'])->assertStatus(422)->assertJsonPath('error', 'prohibited');
        $this->postJson('/api/v1/gambiras/me/listings', [...$base, 'gambira_category_id' => $this->cat('pets'), 'title' => 'Vendo filhote de poodle'])->assertStatus(422)->assertJsonPath('error', 'animals_sale');
        $this->postJson('/api/v1/gambiras/me/listings', [...$base, 'gambira_category_id' => $this->cat('esportes'), 'title' => 'Capacete de moto tamanho 58', 'price_cents' => 15000])->assertCreated();
    }

    public function test_publish_requires_photo_and_risky_listing_goes_to_review(): void
    {
        $this->member();
        $id = $this->listing(publish: false);
        $this->postJson("/api/v1/gambiras/me/listings/$id/publish")->assertStatus(422)->assertJsonPath('error', 'photos_required');
        $this->post("/api/v1/gambiras/me/listings/$id/photos", ['photo' => $this->jpeg()], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.status', 'ready');
        $this->postJson("/api/v1/gambiras/me/listings/$id/publish")->assertOk()->assertJsonPath('data.status', 'active');

        $risky = $this->listing(['title' => 'iPhone 15 Pro lacrado', 'description' => 'Só pix antecipado, envio após pagamento.', 'gambira_category_id' => $this->cat('eletronicos'), 'price_cents' => 300000]);
        $this->assertSame('review', GambiraListing::find($risky)->status);
        $this->getJson("/api/v1/gambiras/$risky")->assertOk(); // o dono vê o próprio anúncio em análise
        app('auth')->forgetGuards();
        $this->getJson("/api/v1/gambiras/$risky")->assertNotFound(); // o público não vê
        $this->assertSame(1, $this->getJson('/api/v1/gambiras/search?q=PS4')->json('meta.total'));
    }

    public function test_public_page_hides_exact_location_and_bump_has_cooldown(): void
    {
        $this->member();
        $id = $this->listing();
        $d = $this->getJson("/api/v1/gambiras/$id")->assertOk()->json('data');
        $this->assertNotEquals(-15.8123, $d['point']['lat']);
        $this->assertSame(500, $d['point']['radius_m']);
        $this->assertTrue($d['accepts_trade']);
        $this->postJson("/api/v1/gambiras/me/listings/$id/bump")->assertStatus(422)->assertJsonPath('error', 'bump_wait');
        $this->travel(8)->days();
        $this->postJson("/api/v1/gambiras/me/listings/$id/bump")->assertOk();
    }

    public function test_chat_offer_trade_deal_and_reviews(): void
    {
        $seller = $this->member('Vendedor');
        $id = $this->listing();
        $buyer = $this->member('Comprador');
        $myItem = $this->listing(['title' => 'Celular Moto G usado', 'gambira_category_id' => $this->cat('eletronicos'), 'price_cents' => 60000]);

        $chat = $this->as($buyer)->postJson("/api/v1/gambiras/me/listings/$id/chat")->assertCreated()->json('data.id');
        $this->postJson("/api/v1/gambiras/me/listings/$id/chat")->assertCreated()->assertJsonPath('data.id', $chat);   // mesma conversa
        $this->postJson("/api/v1/gambiras/me/chats/$chat/messages", ['kind' => 'text', 'body' => 'Ainda tem?'])->assertCreated();
        $offer = $this->postJson("/api/v1/gambiras/me/chats/$chat/messages", ['kind' => 'offer', 'offer_cents' => 80000])->assertCreated()->json('data.id');
        $trade = $this->postJson("/api/v1/gambiras/me/chats/$chat/messages", ['kind' => 'trade', 'trade_listing_id' => $myItem])->assertCreated()->json('data');
        $this->assertSame('Celular Moto G usado', $trade['trade_listing']['title']);
        $this->postJson("/api/v1/gambiras/me/chats/$chat/review", ['stars' => 5])->assertStatus(422)->assertJsonPath('error', 'deal_not_closed');

        $msgs = $this->as($seller)->getJson("/api/v1/gambiras/me/chats/$chat")->assertOk()->json('data.messages');
        $this->assertSame('system', $msgs[0]['kind']);                                       // aviso de segurança
        $this->postJson("/api/v1/gambiras/me/chats/$chat/messages/$offer/answer", ['accept' => true])->assertOk()->assertJsonPath('data.answer', 'accepted');
        $this->postJson("/api/v1/gambiras/me/chats/$chat/deal")->assertNoContent();
        $this->assertSame('sold', GambiraListing::find($id)->status);
        $this->postJson("/api/v1/gambiras/me/chats/$chat/review", ['stars' => 4, 'comment' => 'Pontual'])->assertNoContent();
        $this->as($buyer)->postJson("/api/v1/gambiras/me/chats/$chat/review", ['stars' => 5])->assertNoContent();

        $p = $this->getJson("/api/v1/gambiras/sellers/{$seller->id}")->assertOk()->json('data.profile');
        $this->assertSame(5.0, (float) $p['rating']);
        $this->assertSame(1, $p['deals_count']);
    }

    public function test_cannot_chat_own_listing_and_report_with_block(): void
    {
        $seller = $this->member();
        $id = $this->listing();
        $this->postJson("/api/v1/gambiras/me/listings/$id/chat")->assertStatus(422)->assertJsonPath('error', 'own_listing');

        $buyer = $this->member('Golpista');
        $chat = $this->as($buyer)->postJson("/api/v1/gambiras/me/listings/$id/chat")->json('data.id');
        $this->postJson("/api/v1/gambiras/me/chats/$chat/messages", ['kind' => 'text', 'body' => 'Faz um pix de sinal que eu seguro pra você'])->assertCreated();
        $this->as($seller)->postJson("/api/v1/gambiras/me/chats/$chat/report", ['reason' => 'scam', 'block' => true])->assertNoContent();
        $this->as($buyer)->postJson("/api/v1/gambiras/me/chats/$chat/messages", ['kind' => 'text', 'body' => 'oi?'])->assertForbidden();

        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        $r = $this->getJson('/api/v1/admin/gambiras/reports')->assertOk()->json('data.0');
        $this->assertSame('reported', collect($r['evidence'])->firstWhere('kind', 'text')['from']);
        $this->postJson("/api/v1/admin/gambiras/users/{$buyer->id}/ban", ['banned' => true, 'reason' => 'golpe'])->assertNoContent();
        $this->as($buyer)->getJson('/api/v1/gambiras/me/listings')->assertOk();
        $this->postJson('/api/v1/gambiras/me/listings', ['gambira_category_id' => $this->cat('games'), 'deal' => 'donation', 'title' => 'Doo jogos antigos', 'description' => 'Pode vir buscar.', 'municipality_id' => $this->bsb])->assertForbidden();
    }

    public function test_og_page(): void
    {
        $this->member();
        $id = $this->listing();
        $this->assertStringContainsString('R$ 900', $this->get("/api/v1/gambiras/og/$id")->assertOk()->getContent());
    }
}
