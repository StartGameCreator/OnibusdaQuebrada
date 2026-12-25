<?php

namespace Tests\Feature;

use App\Domains\Carangos\Models\CarListing;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Database\Seeders\CarangosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CarangosTest extends TestCase
{
    use RefreshDatabase;

    private int $bsb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->seed(CarangosSeeder::class);
        Storage::fake('public');
        Storage::fake('local');
        $this->bsb = Municipality::where('slug', 'brasilia-df')->value('id');
    }

    private function brand(string $slug): int
    {
        return (int) DB::table('car_brands')->where('slug', $slug)->value('id');
    }

    private function seller(string $kind = 'private', array $over = []): User
    {
        $u = User::factory()->withRole('passenger')->create();
        Sanctum::actingAs($u);
        $this->putJson('/api/v1/carangos/me/advertiser', ['kind' => $kind, 'display_name' => $kind === 'dealer' ? 'Auto Quebrada Veículos' : 'Zé do Gol', 'phone' => '61999990000', 'cpf' => $kind === 'private' ? self::cpf() : null,
            'municipality_id' => $this->bsb, 'adult' => true, 'accept_terms' => true, ...($kind === 'dealer' ? ['cnpj' => '11.222.333/0001-81', 'address' => 'QNM 10, Ceilândia'] : []), ...$over])->assertOk();
        DB::table('car_advertisers')->where('user_id', $u->id)->update(['created_at' => now()->subMonth()]);

        return $u;
    }

    /** CPF válido e diferente a cada chamada (dígitos calculados pela regra oficial). */
    private static function cpf(): string
    {
        static $n = 100000000;
        $b = (string) ++$n;
        foreach ([9, 10] as $len) {
            $s = 0;
            for ($i = 0; $i < $len; $i++) {
                $s += (int) $b[$i] * ($len + 1 - $i);
            }
            $b .= ($s * 10) % 11 % 10;
        }

        return $b;
    }

    public function test_private_seller_needs_valid_unique_cpf_which_is_never_public(): void
    {
        $u = User::factory()->withRole('passenger')->create();
        Sanctum::actingAs($u);
        $base = ['kind' => 'private', 'display_name' => 'Zé do Gol', 'adult' => true, 'accept_terms' => true];
        $this->putJson('/api/v1/carangos/me/advertiser', $base)->assertStatus(422)->assertJsonPath('error', 'cpf_required');
        $this->putJson('/api/v1/carangos/me/advertiser', [...$base, 'cpf' => '529.982.247-24'])->assertStatus(422)->assertJsonPath('error', 'invalid_cpf');
        $this->putJson('/api/v1/carangos/me/advertiser', [...$base, 'cpf' => '111.111.111-11'])->assertStatus(422)->assertJsonPath('error', 'invalid_cpf');
        $this->putJson('/api/v1/carangos/me/advertiser', [...$base, 'cpf' => '529.982.247-25'])->assertOk()->assertJsonPath('data.cpf_masked', '***.982.247-**')->assertJsonMissingPath('data.cpf');
        $this->assertNotSame('52998224725', DB::table('car_advertisers')->value('cpf'));   // criptografado no banco
        $this->putJson('/api/v1/carangos/me/advertiser', ['kind' => 'private', 'display_name' => 'Zé do Gol 2'])->assertOk();   // já tem CPF: não precisa repetir

        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->putJson('/api/v1/carangos/me/advertiser', [...$base, 'cpf' => '52998224725'])->assertStatus(422)->assertJsonPath('error', 'cpf_in_use');
    }

    private function as(User $u): static
    {
        Sanctum::actingAs($u);

        return $this;
    }

    private function jpeg(): UploadedFile
    {
        $im = imagecreatetruecolor(1200, 800);
        imagefilledrectangle($im, 0, 0, 1200, 800, imagecolorallocate($im, 220, 30, 30));
        $p = tempnam(sys_get_temp_dir(), 'c').'.jpg';
        imagejpeg($im, $p, 90);

        return new UploadedFile($p, 'carro.jpg', 'image/jpeg', null, true);
    }

    private function payload(array $over = []): array
    {
        return [
            'type' => 'car', 'car_brand_id' => $this->brand('volkswagen'), 'model' => 'Gol', 'version' => '1.0 MPI', 'year_manufacture' => 2019, 'year_model' => 2020,
            'km' => 58000, 'fuel' => 'flex', 'transmission' => 'manual', 'body' => 'hatch', 'color' => 'white', 'doors' => 4, 'plate' => 'ABC1D23',
            'description' => 'Carro de garagem, revisões em dia, pneus novos. Não é de leilão.', 'price_cents' => 5500000, 'accepts_trade' => true,
            'features' => ['air', 'power_steering', 'inexistente'], 'history' => ['ipva_paid', 'single_owner'],
            'municipality_id' => $this->bsb, 'neighborhood' => 'Ceilândia Norte', 'lat' => -15.81234, 'lng' => -48.10987, ...$over,
        ];
    }

    private function listing(array $over = [], bool $publish = true): int
    {
        $id = $this->postJson('/api/v1/carangos/me/listings', $this->payload($over))->assertCreated()->json('data.id');
        if ($publish) {
            for ($i = 0; $i < 3; $i++) {
                $this->post("/api/v1/carangos/me/listings/$id/photos", ['photo' => $this->jpeg()], ['Accept' => 'application/json'])->assertCreated();
            }
            $this->postJson("/api/v1/carangos/me/listings/$id/publish")->assertOk();
        }

        return $id;
    }

    public function test_adults_only_dealer_needs_valid_cnpj_and_title_is_built_from_data(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->postJson('/api/v1/carangos/me/listings', $this->payload())->assertStatus(409)->assertJsonPath('error', 'advertiser_required');
        $this->putJson('/api/v1/carangos/me/advertiser', ['kind' => 'private', 'display_name' => 'Zé'])->assertStatus(403)->assertJsonPath('error', 'adult_required');
        $this->putJson('/api/v1/carangos/me/advertiser', ['kind' => 'dealer', 'display_name' => 'Loja', 'cnpj' => '11.222.333/0001-82', 'adult' => true, 'accept_terms' => true])
            ->assertStatus(422)->assertJsonPath('error', 'invalid_cnpj');

        $this->seller();
        $r = $this->postJson('/api/v1/carangos/me/listings', $this->payload())->assertCreated();
        $r->assertJsonPath('data.title', 'Volkswagen Gol 1.0 MPI 2020')->assertJsonPath('data.plate_final', 3)->assertJsonPath('data.features', ['air', 'power_steering']);
        $this->assertNotSame('ABC1D23', DB::table('car_listings')->value('plate'));   // placa criptografada no banco
    }

    public function test_irregular_vehicles_hidden_history_and_bad_years_are_refused(): void
    {
        $this->seller();
        $this->postJson('/api/v1/carangos/me/listings', $this->payload(['description' => 'Vendo carro clonado, preço bom pra sair hoje.']))->assertStatus(422)->assertJsonPath('error', 'prohibited');
        $this->postJson('/api/v1/carangos/me/listings', $this->payload(['description' => 'Carro de leilão com laudo aprovado, ótimo estado.']))->assertStatus(422)->assertJsonPath('error', 'history_required');
        $this->postJson('/api/v1/carangos/me/listings', $this->payload(['description' => 'Carro de leilão com laudo aprovado, ótimo estado.', 'history' => ['auction']]))->assertCreated();
        $this->postJson('/api/v1/carangos/me/listings', $this->payload(['year_manufacture' => 2020, 'year_model' => 2018]))->assertStatus(422)->assertJsonPath('error', 'invalid_year');
        $this->postJson('/api/v1/carangos/me/listings', $this->payload(['car_brand_id' => $this->brand('yamaha')]))->assertStatus(422)->assertJsonPath('error', 'invalid_brand');
        $this->postJson('/api/v1/carangos/me/listings', $this->payload(['condition' => 'new', 'km' => 0]))->assertStatus(422)->assertJsonPath('error', 'new_dealer_only');
        $this->postJson('/api/v1/carangos/me/listings', $this->payload(['plate' => 'XYZ']))->assertStatus(422)->assertJsonPath('error', 'invalid_plate');
    }

    public function test_publishing_needs_photos_first_listing_goes_to_review_and_plate_is_private(): void
    {
        $this->seller();
        $id = $this->listing(publish: false);
        $this->postJson("/api/v1/carangos/me/listings/$id/publish")->assertStatus(422)->assertJsonPath('error', 'photos_required');
        for ($i = 0; $i < 3; $i++) {
            $this->post("/api/v1/carangos/me/listings/$id/photos", ['photo' => $this->jpeg()], ['Accept' => 'application/json'])->assertCreated();
        }
        $this->postJson("/api/v1/carangos/me/listings/$id/publish")->assertOk()->assertJsonPath('data.status', 'review');
        $this->getJson("/api/v1/carangos/$id")->assertNotFound();

        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        $q = $this->getJson('/api/v1/admin/carangos/queue')->assertOk();
        $this->assertContains('primeiro anúncio do anunciante', $q->json('data.0.review_reasons'));
        $this->postJson("/api/v1/admin/carangos/listings/$id/decide", ['action' => 'approve'])->assertOk()->assertJsonPath('data.status', 'published');

        $show = $this->getJson("/api/v1/carangos/$id")->assertOk();
        $show->assertJsonPath('data.plate_final', 3)->assertJsonMissingPath('data.plate')->assertJsonPath('data.fipe', null);
        $this->assertStringNotContainsString('ABC1D23', $show->getContent());
        $this->assertStringNotContainsString('61999990000', $show->getContent());
        $this->assertNotEquals([-15.8123, -48.1099], [$show->json('data.point.lat'), $show->json('data.point.lng')]);   // só área aproximada
        $this->assertCount(3, $show->json('data.photos'));
    }

    public function test_private_seller_can_show_exact_spot_and_dealer_gets_store_map_from_google_link(): void
    {
        $this->seller();
        $id = $this->listing(['show_exact_location' => true]);
        $this->as(User::factory()->withRole('moderator')->create())->postJson("/api/v1/admin/carangos/listings/$id/decide", ['action' => 'approve'])->assertOk();
        $this->getJson("/api/v1/carangos/$id")->assertOk()
            ->assertJsonPath('data.point.exact', true)->assertJsonPath('data.point.lat', -15.8123)->assertJsonPath('data.point.lng', -48.1099);

        // Sem marcar, continua a área aproximada; tirar o ponto desliga o local exato
        $owner = User::find(CarListing::find($id)->user_id);
        $this->as($owner)->patchJson("/api/v1/carangos/me/listings/$id", ['show_exact_location' => false])->assertOk();
        $this->getJson("/api/v1/carangos/$id")->assertJsonPath('data.point.exact', false);
        $this->patchJson("/api/v1/carangos/me/listings/$id", ['show_exact_location' => true, 'lat' => null, 'lng' => null])->assertOk();
        $this->assertFalse(CarListing::find($id)->show_exact_location);

        // Revenda: só link do Google; o ponto da loja vem do próprio link
        $dealer = $this->seller('dealer');
        $this->putJson('/api/v1/carangos/me/advertiser', ['kind' => 'dealer', 'display_name' => 'Auto Quebrada Veículos', 'cnpj' => '11.222.333/0001-81', 'maps_url' => 'https://golpe.example.com/maps'])
            ->assertStatus(422)->assertJsonPath('error', 'maps_link');
        $this->putJson('/api/v1/carangos/me/advertiser', ['kind' => 'dealer', 'display_name' => 'Auto Quebrada Veículos', 'cnpj' => '11.222.333/0001-81', 'phone' => '61999990000',
            'maps_url' => 'https://www.google.com/maps/place/Auto+Quebrada/@-15.8201234,-48.1123456,17z'])->assertOk()->assertJsonPath('data.store_point.lat', -15.8201234);
        $sid = $this->listing(['plate' => 'LOJ1A23']);
        DB::table('car_listings')->where('id', $sid)->update(['status' => 'published', 'published_at' => now()]);
        $this->getJson("/api/v1/carangos/$sid")->assertOk()->assertJsonPath('data.point.store', true)->assertJsonPath('data.point.lng', -48.1123456)
            ->assertJsonPath('data.advertiser.maps_url', 'https://www.google.com/maps/place/Auto+Quebrada/@-15.8201234,-48.1123456,17z')->assertJsonPath('data.advertiser.whatsapp', true);
        $this->assertSame($dealer->id, CarListing::find($sid)->user_id);
    }

    public function test_superadmin_switch_turns_off_review_and_releases_waiting_listings(): void
    {
        $seller = $this->seller();
        $waiting = $this->listing();
        $this->assertSame('review', CarListing::find($waiting)->status);

        $this->as(User::factory()->withRole('moderator')->create())->putJson('/api/v1/admin/moderacao-previa', ['sector' => 'carangos', 'enabled' => false])->assertForbidden();
        $admin = User::factory()->withRole('super_admin')->create();
        $this->as($admin)->getJson('/api/v1/admin/moderacao-previa')->assertOk()->assertJsonPath('data.0.key', 'carangos')->assertJsonPath('data.0.waiting', 1);
        $this->putJson('/api/v1/admin/moderacao-previa', ['sector' => 'radio', 'enabled' => false])->assertUnprocessable();
        $this->putJson('/api/v1/admin/moderacao-previa', ['sector' => 'carangos', 'enabled' => false])->assertOk()
            ->assertJsonPath('meta.released', 1)->assertJsonPath('data.0.enabled', false)->assertJsonPath('data.2.enabled', true);
        $this->assertSame('published', CarListing::find($waiting)->status);
        $this->assertNotNull(CarListing::find($waiting)->published_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.prepublish.disabled']);

        // Desligada: primeiro anúncio de outra conta vai direto ao ar
        $this->seller();
        $this->assertSame('published', CarListing::find($this->listing(['plate' => 'QWE4R56']))->status);

        // Ligada de novo: sinal de risco volta a segurar o anúncio
        $this->as($admin)->putJson('/api/v1/admin/moderacao-previa', ['sector' => 'carangos', 'enabled' => true])->assertOk()->assertJsonPath('meta.released', 0);
        $this->as($seller);
        $this->assertSame('review', CarListing::find($this->listing(['plate' => 'RTY7U89', 'description' => 'Carro de garagem, revisões em dia. Fotos em www.exemplo.com.br']))->status);
    }

    public function test_scam_signs_and_same_plate_from_another_seller_go_to_review(): void
    {
        $a = $this->seller();
        $first = $this->listing();
        $this->as(User::factory()->withRole('moderator')->create())->postJson("/api/v1/admin/carangos/listings/$first/decide", ['action' => 'approve'])->assertOk();

        $this->as($a);
        $second = $this->listing(['plate' => 'DEF4567', 'description' => 'Estou viajando, pago o frete. Pix antecipado garante a reserva.']);
        $this->assertSame('review', CarListing::find($second)->status);

        $this->seller();
        $clone = $this->listing(['plate' => 'abc-1d23']);
        $this->assertContains('mesma placa anunciada por outra pessoa', CarListing::find($clone)->review_reasons);
    }

    public function test_search_filters_compare_and_dealer_page(): void
    {
        $dealer = $this->seller('dealer');
        $this->as(User::factory()->withRole('moderator')->create())->patchJson("/api/v1/admin/carangos/advertisers/{$dealer->id}", ['verify_cnpj' => true])->assertOk()->assertJsonPath('data.verified', true);
        $this->as($dealer);
        $a = $this->listing();
        $b = $this->listing(['model' => 'Polo', 'version' => '1.0 TSI', 'year_manufacture' => 2022, 'year_model' => 2023, 'km' => 15000, 'transmission' => 'automatic', 'price_cents' => 9800000, 'plate' => 'GHI5J67']);
        $c = $this->listing(['condition' => 'new', 'km' => 0, 'model' => 'T-Cross', 'year_manufacture' => 2025, 'year_model' => 2026, 'price_cents' => 15000000, 'plate' => null]);
        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        foreach ([$a, $b, $c] as $id) {
            $this->postJson("/api/v1/admin/carangos/listings/$id/decide", ['action' => 'approve']);
        }

        $this->getJson('/api/v1/carangos/search?brand=volkswagen&transmission[]=automatic')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $b);
        $this->getJson('/api/v1/carangos/search?year_min=2023&sort=price_asc')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', $b);
        $this->getJson('/api/v1/carangos/search?condition=new')->assertOk()->assertJsonPath('data.0.dealer', true);
        $this->getJson('/api/v1/carangos/search?price_max=60000&dealer=yes')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/carangos/models?brand=volkswagen')->assertOk()->assertJsonPath('data.Gol', 1)->assertJsonPath('models.0', ['name' => 'Gol', 'total' => 1])->assertJsonCount(3, 'models');
        // Modelo é palavra inteira: "Go" não acha "Gol" (nem "Gol" acharia "Golf")
        $this->getJson('/api/v1/carangos/search?brand=volkswagen&model=gol')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/carangos/search?brand=volkswagen&model=Go')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson("/api/v1/carangos/compare?ids=$a,$b")->assertOk()->assertJsonCount(2, 'data');
        $this->getJson("/api/v1/carangos/dealers/{$dealer->id}")->assertOk()->assertJsonPath('data.stock', 3)->assertJsonPath('data.verified', true);
        $this->getJson("/api/v1/carangos/$a")->assertOk()->assertJsonPath('data.meeting_points', [])->assertJsonPath('data.point', null);   // revenda recebe na loja
    }

    public function test_leads_whatsapp_report_and_suspension(): void
    {
        $seller = $this->seller();
        $id = $this->listing();
        $this->as(User::factory()->withRole('moderator')->create())->postJson("/api/v1/admin/carangos/listings/$id/decide", ['action' => 'approve'])->assertOk();

        $buyer = User::factory()->withRole('passenger')->create();
        $this->as($buyer)->postJson("/api/v1/carangos/$id/leads", ['name' => 'Ana', 'phone' => '61988887777', 'message' => 'Ainda está disponível?', 'offer_cents' => 5200000,
            'trade_vehicle' => 'Uno 2012', 'wants_financing' => true, 'accept_privacy' => true])->assertCreated();
        $this->postJson("/api/v1/carangos/$id/whatsapp")->assertOk()->assertJsonPath('data.url', fn ($u) => str_starts_with($u, 'https://wa.me/5561999990000?text='));
        $this->postJson("/api/v1/carangos/$id/report", ['reason' => 'hidden_history', 'details' => 'Vi no laudo que é de leilão'])->assertNoContent();

        $this->as($seller)->getJson('/api/v1/carangos/me/leads')->assertOk()->assertJsonPath('data.0.offer_cents', 5200000)->assertJsonPath('data.0.trade_vehicle', 'Uno 2012')
            ->assertJsonPath('meta.whatsapp_clicks_30d', 1);
        $this->getJson('/api/v1/carangos/me/advertiser')->assertOk()->assertJsonPath('meta.unread_leads', 1);
        $this->postJson("/api/v1/carangos/$id/leads", ['name' => 'Eu', 'phone' => '61900000000', 'message' => 'Teste do próprio', 'accept_privacy' => true])->assertStatus(422)->assertJsonPath('error', 'own_listing');

        $mod = User::factory()->withRole('moderator')->create();
        $this->as($mod)->getJson('/api/v1/admin/carangos/reports')->assertOk()->assertJsonPath('data.0.reason', 'hidden_history');
        $this->patchJson("/api/v1/admin/carangos/advertisers/{$seller->id}", ['suspend' => true, 'reason' => 'Escondeu leilão'])->assertOk();
        $this->getJson("/api/v1/carangos/$id")->assertStatus(410);
        $this->as($seller)->postJson('/api/v1/carangos/me/listings', $this->payload())->assertStatus(403)->assertJsonPath('error', 'suspended');
    }

    public function test_sold_page_fipe_disabled_and_og(): void
    {
        $this->seller();
        $id = $this->listing();
        $this->as(User::factory()->withRole('moderator')->create())->postJson("/api/v1/admin/carangos/listings/$id/decide", ['action' => 'approve'])->assertOk();
        $this->get("/api/v1/carangos/og/$id")->assertOk()->assertSee('Volkswagen Gol 1.0 MPI 2020 · R$ 55.000', false)->assertSee('og:image', false)
            ->assertSee('og:image:type" content="image/jpeg', false)->assertDontSee('.webp"', false);   // WhatsApp não mostra WebP
        $this->getJson('/api/v1/carangos/fipe/car/brands')->assertStatus(503)->assertJsonPath('error', 'fipe_disabled');
        $this->getJson('/api/v1/carangos/catalog')->assertOk()->assertJsonPath('data.fipe_enabled', false);

        $owner = CarListing::find($id)->user_id;
        $this->as(User::find($owner))->postJson("/api/v1/carangos/me/listings/$id/sold")->assertOk()->assertJsonPath('data.status', 'sold');
        $this->getJson("/api/v1/carangos/$id")->assertStatus(410)->assertJsonPath('message', 'Este veículo foi vendido.');
    }
}
