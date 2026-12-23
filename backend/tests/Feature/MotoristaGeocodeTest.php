<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class MotoristaGeocodeTest extends TestCase
{
    private const URL = '/api/v1/motorista/geo/reverse?lat=-16.09662&lng=-47.94606';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google_maps.server_key' => 'chave-de-teste-do-servidor']);
    }

    public function test_denied_answer_is_logged_and_not_cached(): void
    {
        Log::spy();
        Http::fake(['maps.googleapis.com/*' => Http::sequence()
            ->push(['status' => 'REQUEST_DENIED', 'results' => []])
            ->push(['status' => 'OK', 'results' => [['formatted_address' => 'Rua 1, Cidade Ocidental - GO, Brasil', 'address_components' => [
                ['short_name' => 'Rua 1', 'types' => ['route']], ['short_name' => 'Cidade Ocidental', 'types' => ['administrative_area_level_2']],
            ]]]])]);

        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.source', 'point');
        Log::shouldHaveReceived('warning')->once()->with('rides.google.reverse', ['status' => 200, 'google_status' => 'REQUEST_DENIED']);

        // Assim que o Google responde, o endereço aparece; depois disso vem do cache
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.source', 'google')->assertJsonPath('data.address', 'Rua 1, Cidade Ocidental');
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.source', 'google');
        Http::assertSentCount(2);
    }
}
