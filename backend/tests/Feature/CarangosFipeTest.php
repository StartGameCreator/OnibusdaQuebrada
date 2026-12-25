<?php

namespace Tests\Feature;

use App\Domains\Carangos\Models\CarListing;
use App\Domains\Carangos\Services\FipeClient;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Database\Seeders\CarangosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Tabela FIPE com o provedor simulado (nomes e preços fictícios, no formato da Fipe API v2). */
class CarangosFipeTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://fipe.test/api/v2';

    private bool $down = false;

    private string $reference = '320';

    protected function setUp(): void
    {
        parent::setUp();
        config(['onibus.carangos.fipe_enabled' => true, 'onibus.carangos.fipe_api_url' => self::API, 'onibus.carangos.fipe_api_token' => '', 'onibus.carangos.fipe_daily_limit' => 100]);
        Http::preventStrayRequests();
        Http::fake(function (Request $r) {
            if ($this->down) {
                return Http::response('', 500);
            }
            $price = fn (int $year, string $fuel, string $v) => ['brand' => 'Teste', 'codeFipe' => '005340-6', 'fuel' => $fuel, 'model' => 'Modelo Teste 1.0', 'modelYear' => $year, 'price' => $v, 'referenceMonth' => 'dezembro de 2026'];

            [$path, $query] = [...explode('?', substr($r->url(), strlen(self::API))), ''];
            // Todo pedido precisa dizer o mês, senão o cache do provedor devolve o mês passado
            $this->assertStringContainsString($path === '/references' ? 'd=20' : 'reference='.$this->reference, $query);

            return match ($path) {
                '/references' => Http::response([['code' => '319', 'month' => 'novembro/2026'], ['code' => $this->reference, 'month' => 'dezembro/2026']]),
                '/cars/brands' => Http::response([['code' => '59', 'name' => 'Marca '.$this->reference], ['code' => '29', 'name' => 'Jeep']]),
                '/cars/brands/29/models' => Http::response([['code' => '1', 'name' => 'COMPASS LIMITED 2.0 Flex'], ['code' => '2', 'name' => 'Compass Sport 2.0'], ['code' => '3', 'name' => 'Grand Cherokee Laredo 3.6']]),
                '/cars/brands/59/models/1/years' => Http::response([['code' => '32000-5', 'name' => '32000 Flex'], ['code' => '2020-5', 'name' => '2020 Flex']]),
                '/cars/brands/59/models/1/years/2020-5', '/cars/005340-6/years/2020-5' => Http::response($price(2020, 'Flex', 'R$ 50.000,00')),
                '/cars/005340-6/years' => Http::response([['code' => '2020-1', 'name' => '2020 Gasolina'], ['code' => '2020-5', 'name' => '2020 Flex'], ['code' => '32000-5', 'name' => '32000 Flex']]),
                '/cars/005340-6/years/2020-1' => Http::response($price(2020, 'Gasolina', 'R$ 48.123,50')),
                '/cars/005340-6/years/32000-5' => Http::response($price(32000, 'Flex', 'R$ 90.000,00')),
                default => Http::response(['error' => 'not found'], 404),
            };
        });
    }

    private function listing(array $over = []): CarListing
    {
        return new CarListing(['type' => 'car', 'condition' => 'used', 'fuel' => 'flex', 'year_model' => 2020, 'fipe_code' => '005340-6', ...$over]);
    }

    public function test_public_lookup_is_cached_and_shaped(): void
    {
        $this->getJson('/api/v1/carangos/catalog')->assertOk()->assertJsonPath('data.fipe_enabled', true);
        $this->getJson('/api/v1/carangos/fipe/car/brands')->assertOk()->assertJsonPath('data.0.code', '59');
        $this->getJson('/api/v1/carangos/fipe/car/brands')->assertOk();
        Http::assertSentCount(2);   // referência + marcas, uma vez só
        $this->getJson('/api/v1/carangos/fipe/car/brands/59/models/1/years')->assertOk()->assertJsonPath('data.0.name', '0 km Flex');
        $this->getJson('/api/v1/carangos/fipe/car/brands/59/models/1/years/2020-5')->assertOk()
            ->assertJsonPath('data.price_cents', 5000000)->assertJsonPath('data.reference_month', 'dezembro de 2026')->assertJsonPath('data.fipe_code', '005340-6');
        $this->getJson('/api/v1/carangos/fipe/car/brands/59/models/9/years')->assertStatus(404)->assertJsonPath('error', 'fipe_not_found');
    }

    public function test_new_reference_refreshes_and_failure_keeps_last_answer(): void
    {
        $url = '/api/v1/carangos/fipe/car/brands';
        $this->getJson($url)->assertJsonPath('data.0.name', 'Marca 320');
        $this->reference = '321';
        $this->getJson($url)->assertJsonPath('data.0.name', 'Marca 320');
        $this->travel(7)->hours();
        $this->getJson($url)->assertJsonPath('data.0.name', 'Marca 321');

        $this->down = true;
        $this->travel(7)->hours();
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.name', 'Marca 321');
        // Nunca consultado e provedor fora: avisa, sem insistir a cada visita
        $sent = count(Http::recorded());
        $this->getJson('/api/v1/carangos/fipe/car/brands/59/models/1/years')->assertStatus(503)->assertJsonPath('error', 'fipe_unavailable');
        $this->assertCount($sent, Http::recorded());
    }

    public function test_daily_limit_and_token_header(): void
    {
        config(['onibus.carangos.fipe_daily_limit' => 2, 'onibus.carangos.fipe_api_token' => 'tok']);
        $this->getJson('/api/v1/carangos/fipe/car/brands')->assertOk();
        $this->getJson('/api/v1/carangos/fipe/car/brands/59/models/1/years')->assertStatus(503);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->hasHeader('X-Subscription-Token', 'tok'));
    }

    public function test_listing_uses_chosen_version_or_matches_by_fuel(): void
    {
        $f = app(FipeClient::class);
        $this->assertSame(5000000, $f->forListing($this->listing())['price_cents']);
        $this->assertSame(4812350, $f->forListing($this->listing(['fipe_year' => '2020-1']))['price_cents']);
        // Escolha de outro ano não vale para este anúncio
        $this->assertSame(5000000, $f->forListing($this->listing(['fipe_year' => '2018-1']))['price_cents']);
        $this->assertNull($f->forListing($this->listing(['fuel' => 'diesel'])));
        $this->assertNull($f->forListing($this->listing(['year_model' => 2015])));
        $this->assertNull($f->forListing($this->listing(['fipe_code' => null])));
        $new = $f->forListing($this->listing(['condition' => 'new', 'year_model' => 2027]));
        $this->assertSame([9000000, true], [$new['price_cents'], $new['zero_km']]);
    }

    public function test_owner_saves_fipe_choice_and_page_shows_reference(): void
    {
        $this->seedBase();
        $this->seed(CarangosSeeder::class);
        $city = Municipality::where('slug', 'brasilia-df')->value('id');
        Sanctum::actingAs(User::factory()->withRole('passenger')->create());
        $this->putJson('/api/v1/carangos/me/advertiser', ['kind' => 'private', 'display_name' => 'Pessoa Teste', 'cpf' => '529.982.247-25', 'phone' => '61999990000', 'municipality_id' => $city, 'adult' => true, 'accept_terms' => true])->assertOk();
        $body = ['type' => 'car', 'car_brand_id' => DB::table('car_brands')->where('slug', 'volkswagen')->value('id'), 'model' => 'Gol', 'year_manufacture' => 2019, 'year_model' => 2020, 'km' => 58000,
            'fuel' => 'flex', 'description' => 'Carro de garagem, revisões em dia, pneus novos.', 'price_cents' => 5500000, 'municipality_id' => $city];
        $id = $this->postJson('/api/v1/carangos/me/listings', [...$body, 'fipe_code' => '005340-6', 'fipe_year' => '2020-1'])->assertCreated()->assertJsonPath('data.fipe_year', '2020-1')->json('data.id');
        CarListing::whereKey($id)->update(['status' => 'published', 'published_at' => now()]);
        $this->getJson("/api/v1/carangos/{$id}")->assertOk()->assertJsonPath('data.fipe.price_cents', 4812350);

        // Cartão da busca: valor guardado, sem consultar o provedor
        $sent = count(Http::recorded());
        $this->getJson('/api/v1/carangos/search')->assertOk()->assertJsonPath('data.0.fipe_price_cents', 4812350)->assertJsonPath('data.0.fipe_month', 'dezembro de 2026');
        $this->assertCount($sent, Http::recorded());

        // Trocou a versão: o valor acompanha
        $this->patchJson("/api/v1/carangos/me/listings/{$id}", ['fipe_code' => '005340-6', 'fipe_year' => '2020-5'])->assertOk()->assertJsonPath('data.fipe_price_cents', 5000000);

        // Tabela nova: provedor fora mantém o valor anterior; de volta, atualiza sem mexer na data do anúncio
        $updated = CarListing::find($id)->updated_at;
        CarListing::withoutTimestamps(fn () => CarListing::whereKey($id)->update(['fipe_price_cents' => 1, 'fipe_reference' => '320']));
        $this->reference = '321';
        $this->travel(7)->hours();
        $f = app(FipeClient::class);
        $f->brands('car');
        $this->down = true;
        $this->assertSame(0, $f->refreshPublished());
        $this->assertSame(1, CarListing::find($id)->fipe_price_cents);
        $this->down = false;
        $this->travel(3)->minutes();
        $this->assertSame(1, $f->refreshPublished());
        $this->assertSame(0, $f->refreshPublished());
        $l = CarListing::find($id);
        $this->assertSame([5000000, '321'], [$l->fipe_price_cents, $l->fipe_reference]);
        $this->assertEquals($updated, $l->updated_at);

        $this->patchJson("/api/v1/carangos/me/listings/{$id}", ['fipe_code' => null, 'fipe_year' => '2020-1'])->assertOk()->assertJsonPath('data.fipe_year', null)->assertJsonPath('data.fipe_price_cents', null);
    }

    public function test_brand_models_come_as_a_list_grouped_from_fipe(): void
    {
        $this->seed(CarangosSeeder::class);
        $url = '/api/v1/carangos/models?brand=jeep&type=car';
        $this->getJson($url)->assertOk()->assertJsonMissingPath('catalog')
            ->assertJsonPath('models', [['name' => 'Compass', 'total' => 0], ['name' => 'Grand Cherokee', 'total' => 0]]);
        $this->getJson($url.'&versions=1')->assertOk()->assertJsonPath('catalog.0.name', 'Compass')
            ->assertJsonPath('catalog.0.versions.0', ['code' => '1', 'brand' => '29', 'name' => 'LIMITED 2.0 Flex']);
        // Marca que a FIPE não tem, ou FIPE desligada: lista vazia, sem erro (o formulário aceita digitar)
        $this->getJson('/api/v1/carangos/models?brand=outra&type=car&versions=1')->assertOk()->assertJsonPath('catalog', [])->assertJsonPath('models', []);
        config(['onibus.carangos.fipe_enabled' => false]);
        $this->getJson($url)->assertOk()->assertJsonPath('models', []);
    }
}
