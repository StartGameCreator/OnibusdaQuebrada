<?php

namespace Tests\Feature;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Models\State;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Importador do IBGE com respostas simuladas no formato da API de Localidades e da malha. */
class IbgeImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_imports_states_and_municipalities_keeping_existing_and_new_ones_inactive(): void
    {
        $this->seedBase();
        Http::preventStrayRequests();
        Http::fake([
            '*/api/v1/localidades/estados?*' => Http::response([
                ['id' => 53, 'sigla' => 'DF', 'nome' => 'Distrito Federal', 'regiao' => ['id' => 5, 'sigla' => 'CO', 'nome' => 'Centro-Oeste']],
                ['id' => 29, 'sigla' => 'BA', 'nome' => 'Bahia', 'regiao' => ['id' => 2, 'sigla' => 'NE', 'nome' => 'Nordeste']],
            ]),
            '*/api/v1/localidades/estados/DF/municipios*' => Http::response([['id' => 5300108, 'nome' => 'Brasília']]),
            '*/api/v1/localidades/estados/BA/municipios*' => Http::response([['id' => 2927408, 'nome' => 'Salvador'], ['id' => 2910800, 'nome' => 'Feira de Santana']]),
            '*/api/v3/malhas/estados/DF*' => Http::response(['type' => 'FeatureCollection', 'features' => []]),
            '*/api/v3/malhas/estados/BA*' => Http::response(['type' => 'FeatureCollection', 'features' => [
                ['type' => 'Feature', 'properties' => ['codarea' => '2927408'], 'geometry' => ['type' => 'Polygon', 'coordinates' => [[[-38.6, -13.0], [-38.4, -13.0], [-38.4, -12.8], [-38.6, -12.8], [-38.6, -13.0]]]]],
            ]]),
        ]);
        $brasiliaId = Municipality::where('slug', 'brasilia-df')->value('id');

        $this->artisan('geo:ibge --centroids --uf=DF --uf=BA')->assertSuccessful();

        $this->assertSame('Nordeste', State::where('uf', 'BA')->value('region_name'));
        $this->assertSame($brasiliaId, Municipality::where('ibge_code', '5300108')->value('id'));       // não duplica
        $salvador = Municipality::where('ibge_code', '2927408')->first();
        $this->assertSame(['BA', 'salvador-ba', false], [$salvador->uf, $salvador->slug, $salvador->is_active]);   // novo entra inativo
        $this->assertEqualsWithDelta(-12.9, $salvador->center_lat, 0.001);
        $this->assertEqualsWithDelta(-38.5, $salvador->center_lng, 0.001);

        $this->getJson('/api/v1/geo/states')->assertOk()->assertJsonFragment(['uf' => 'BA', 'region_name' => 'Nordeste']);
        $this->getJson('/api/v1/geo/states/ba/municipalities?q=feira')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.ibge_code', '2910800');
        $this->getJson('/api/v1/municipalities')->assertOk()->assertJsonMissing(['name' => 'Salvador']);                  // Ônibus continua só no DF e Entorno
    }

    public function test_ibge_failure_writes_nothing(): void
    {
        $this->seedBase();
        Http::fake(['*' => Http::response('erro', 503)]);
        $before = Municipality::count();
        $this->artisan('geo:ibge')->assertFailed();
        $this->assertSame($before, Municipality::count());
    }
}
