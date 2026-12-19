<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyPhoto;
use App\Domains\RealEstate\Services\ListingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RealEstateTest extends TestCase
{
    use RefreshDatabase;

    private int $bsb;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        Storage::fake('public');
        Storage::fake('local');
        $this->bsb = Municipality::where('slug', 'brasilia-df')->value('id');
    }

    private function jpeg(int $w = 1200, int $h = 900): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, $w, $h, imagecolorallocate($im, 200, 120, 40));
        $path = tempnam(sys_get_temp_dir(), 'img').'.jpg';
        imagejpeg($im, $path, 92);

        return new UploadedFile($path, 'sala.jpg', 'image/jpeg', null, true);
    }

    private function advertiser(string $kind = 'owner'): User
    {
        $u = User::factory()->withRole('passenger')->create();
        Sanctum::actingAs($u);
        $this->putJson('/api/v1/imoveis/me/advertiser', ['kind' => $kind, 'display_name' => 'Dona Maria', 'phone' => '(61) 99999-0000', 'whatsapp' => true, 'creci' => $kind === 'owner' ? null : '12345-F'])->assertOk();

        return $u;
    }

    private function listing(array $over = []): int
    {
        return $this->postJson('/api/v1/imoveis/me/listings', [
            'purpose' => 'rent', 'type' => 'apartment', 'title' => 'Apartamento 2 quartos perto do metrô',
            'description' => 'Apartamento arejado, com varanda, perto do metrô e de pontos de ônibus. Sol da manhã.',
            'price_cents' => 180000, 'condo_fee_cents' => 35000, 'area_m2' => 62, 'bedrooms' => 2, 'suites' => 1, 'bathrooms' => 2, 'parking' => 1,
            'municipality_id' => $this->bsb, 'neighborhood' => 'Águas Claras', 'street' => 'Rua 25 Norte', 'number' => '10',
            'lat' => -15.8350, 'lng' => -48.0260, 'amenities' => ['pool', 'gym', 'invalida'], ...$over,
        ])->assertCreated()->json('data.id');
    }

    public function test_photo_is_converted_to_webp_versions_and_original_is_discarded(): void
    {
        $this->advertiser();
        $id = $this->listing();
        $photo = $this->post("/api/v1/imoveis/me/listings/$id/photos", ['photo' => $this->jpeg(2000, 1500)], ['Accept' => 'application/json'])->assertCreated()->json('data');

        $this->assertSame('ready', $photo['status']);                       // fila síncrona nos testes
        $p = PropertyPhoto::find($photo['id']);
        $this->assertSame([480, 960, 1600], $p->widths);
        foreach ([480, 960, 1600] as $w) {
            Storage::disk('public')->assertExists($p->path($w));
            $this->assertSame('image/webp', getimagesizefromstring(Storage::disk('public')->get($p->path($w)))['mime']);
        }
        $this->assertSame([], Storage::disk('local')->allFiles('imoveis-tmp'));   // original apagado
        $this->assertStringStartsWith('data:image/webp;base64,', $p->placeholder);
        $this->assertStringContainsString('960w', $photo['srcset']);
        $this->assertSame($p->id, Property::find($id)->cover_photo_id);
    }

    public function test_too_small_or_invalid_photo_fails_with_clear_message(): void
    {
        $this->advertiser();
        $id = $this->listing();
        $photo = $this->post("/api/v1/imoveis/me/listings/$id/photos", ['photo' => $this->jpeg(400, 300)], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertSame('failed', $photo['status']);
        $this->assertStringContainsString('pequena demais', $photo['error']);
        $this->post("/api/v1/imoveis/me/listings/$id/photos", ['photo' => UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
    }

    public function test_listing_goes_through_moderation_and_then_appears_in_search_with_approximate_location(): void
    {
        $this->advertiser();
        $id = $this->listing();
        $this->postJson("/api/v1/imoveis/me/listings/$id/submit")->assertStatus(422)->assertJsonPath('error', 'photos_required');
        $this->post("/api/v1/imoveis/me/listings/$id/photos", ['photo' => $this->jpeg()], ['Accept' => 'application/json'])->assertCreated();
        $this->postJson("/api/v1/imoveis/me/listings/$id/submit")->assertOk()->assertJsonPath('data.status', 'pending');

        $this->getJson("/api/v1/imoveis/$id")->assertNotFound();                 // ainda não aparece
        $this->assertSame(0, $this->getJson('/api/v1/imoveis/search?purpose=rent')->json('meta.total'));

        Sanctum::actingAs(User::factory()->withRole('moderator')->create());
        $this->postJson("/api/v1/admin/imoveis/listings/$id/decide", ['action' => 'approve'])->assertOk()->assertJsonPath('data.status', 'published');

        $r = $this->getJson('/api/v1/imoveis/search?purpose=rent&bedrooms=2&price_max=2000&types[]=apartment')->assertOk()->json();
        $this->assertSame(1, $r['meta']['total']);
        $this->assertSame(0, $this->getJson('/api/v1/imoveis/search?purpose=rent&price_max=1000')->json('meta.total'));
        $this->assertSame(0, $this->getJson('/api/v1/imoveis/search?purpose=sale')->json('meta.total'));

        $d = $this->getJson("/api/v1/imoveis/$id")->assertOk()->json('data');
        $this->assertFalse($d['point']['exact']);
        $this->assertNotEquals(-15.835, $d['point']['lat']);                     // endereço não revelado
        $this->assertSame('Águas Claras', $d['address']);
        $this->assertSame(['pool', 'gym'], array_column($d['amenities'], 'key'));
        $this->assertArrayNotHasKey('phone', $d['advertiser']);
    }

    public function test_content_edit_on_published_listing_returns_to_moderation_but_price_change_does_not(): void
    {
        $this->advertiser();
        $id = $this->listing();
        $this->post("/api/v1/imoveis/me/listings/$id/photos", ['photo' => $this->jpeg()], ['Accept' => 'application/json']);
        $this->postJson("/api/v1/imoveis/me/listings/$id/submit");
        Property::whereKey($id)->update(['status' => 'published', 'published_at' => now(), 'expires_at' => now()->addDays(60)]);

        $this->patchJson("/api/v1/imoveis/me/listings/$id", ['price_cents' => 170000])->assertOk()->assertJsonPath('data.status', 'published');
        $this->patchJson("/api/v1/imoveis/me/listings/$id", ['description' => 'Texto novo com mais de trinta caracteres para revisão.'])->assertOk()->assertJsonPath('data.status', 'pending');
    }

    public function test_leads_whatsapp_and_owner_isolation(): void
    {
        $owner = $this->advertiser();
        $id = $this->listing();
        Property::whereKey($id)->update(['status' => 'published', 'published_at' => now(), 'expires_at' => now()->addDays(60)]);

        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->postJson("/api/v1/imoveis/$id/leads", ['name' => 'João', 'phone' => '61988887777', 'message' => 'Ainda está disponível?', 'accept_privacy' => true])->assertCreated();
        $this->postJson("/api/v1/imoveis/$id/leads", ['name' => 'Robô', 'email' => 'a@b.com', 'message' => 'spam spam', 'website' => 'x', 'accept_privacy' => true])->assertUnprocessable();
        $wa = $this->postJson("/api/v1/imoveis/$id/whatsapp")->assertOk()->json('data.url');
        $this->assertStringStartsWith('https://wa.me/5561999990000?text=', $wa);

        // Outro usuário não mexe no anúncio
        $this->patchJson("/api/v1/imoveis/me/listings/$id", ['price_cents' => 1])->assertNotFound();

        Sanctum::actingAs($owner);
        $leads = $this->getJson('/api/v1/imoveis/me/leads')->assertOk()->json();
        $this->assertCount(1, $leads['data']);
        $this->assertSame('61988887777', $leads['data'][0]['phone']);
        $this->assertSame(1, $leads['meta']['whatsapp_clicks_30d']);
    }

    public function test_broker_needs_creci_and_listings_expire(): void
    {
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->putJson('/api/v1/imoveis/me/advertiser', ['kind' => 'broker', 'display_name' => 'Corretor Zé'])->assertStatus(422)->assertJsonPath('error', 'creci_required');

        $this->advertiser('broker');
        $id = $this->listing(['purpose' => 'sale', 'price_cents' => 45000000]);
        Property::whereKey($id)->update(['status' => 'published', 'published_at' => now()->subDays(61), 'expires_at' => now()->subDay()]);
        app(ListingService::class)->expire();
        $this->assertSame('expired', Property::find($id)->status);
        $this->postJson("/api/v1/imoveis/me/listings/$id/renew")->assertOk()->assertJsonPath('data.status', 'published');
    }

    public function test_og_page_for_social_bots(): void
    {
        $this->advertiser();
        $id = $this->listing();
        Property::whereKey($id)->update(['status' => 'published', 'published_at' => now(), 'expires_at' => now()->addDays(60)]);
        $html = $this->get("/api/v1/imoveis/og/$id")->assertOk()->getContent();
        $this->assertStringContainsString('og:title', $html);
        $this->assertStringContainsString('R$ 1.800/mês', $html);
    }
}
