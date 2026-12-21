<?php

namespace App\Integrations\Marketing;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Teste de conexão das APIs de eventos do servidor. Manda um único evento "PageView" de teste, identificado só por
 * um external_id fixo em SHA-256 (nenhum dado de pessoa real), e no Meta/TikTok sempre com o código de evento de
 * teste — o evento aparece em "Eventos de teste" e não entra nos relatórios. Endpoints conferidos em 21/12/2026:
 * Graph API v26.0 (/{pixel}/events) e TikTok Business API v1.3 (/event/track/). A versão do Graph vem do config.
 */
class HttpServerEventsClient implements ServerEventsClient
{
    private const TEST_URL = 'https://daquebrada.app.br/';

    public function test(string $provider): array
    {
        try {
            return match ($provider) {
                'meta' => $this->meta(),
                'tiktok' => $this->tiktok(),
                'google' => $this->ga4(),
                default => ['ok' => false, 'message' => 'Este provedor não tem teste de servidor.'],
            };
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'message' => 'Não foi possível falar com a plataforma agora. Tente de novo em alguns minutos.'];
        }
    }

    private function externalId(): string
    {
        return hash('sha256', 'teste-painel-daquebrada');
    }

    private function meta(): array
    {
        $pixel = config('marketing.meta_pixel_id');
        $token = config('marketing.meta_capi_token');
        $code = config('marketing.meta_test_code');
        if (! $pixel || ! $token || ! $code) {
            return ['ok' => false, 'message' => 'Preencha o ID do Pixel, o token da API de Conversões e o código de evento de teste.'];
        }
        $version = preg_match('/^v[0-9]{2}\.[0-9]$/', (string) config('marketing.meta_graph_version')) ? config('marketing.meta_graph_version') : 'v26.0';
        $res = Http::acceptJson()->timeout(15)->post("https://graph.facebook.com/{$version}/{$pixel}/events", [
            'access_token' => $token,
            'test_event_code' => $code,
            'data' => [[
                'event_name' => 'PageView', 'event_time' => time(), 'action_source' => 'website',
                'event_source_url' => self::TEST_URL, 'user_data' => ['external_id' => [$this->externalId()]],
            ]],
        ]);
        if ($res->successful() && (int) $res->json('events_received') >= 1) {
            return ['ok' => true, 'message' => 'O Meta recebeu o evento de teste. Confira em Gerenciador de Eventos → Eventos de teste.'];
        }

        return ['ok' => false, 'message' => 'O Meta recusou: '.mb_substr((string) $res->json('error.message', 'resposta inesperada'), 0, 200)];
    }

    private function tiktok(): array
    {
        $pixel = config('marketing.tiktok_pixel_id');
        $token = config('marketing.tiktok_token');
        $code = config('marketing.tiktok_test_code');
        if (! $pixel || ! $token || ! $code) {
            return ['ok' => false, 'message' => 'Preencha o código do Pixel, o token da Events API e o código de evento de teste.'];
        }
        $res = Http::acceptJson()->timeout(15)->withHeaders(['Access-Token' => $token])->post('https://business-api.tiktok.com/open_api/v1.3/event/track/', [
            'event_source' => 'web', 'event_source_id' => $pixel, 'test_event_code' => $code,
            'data' => [[
                'event' => 'ViewContent', 'event_time' => time(),
                'page' => ['url' => self::TEST_URL], 'user' => ['external_id' => $this->externalId()],
            ]],
        ]);
        if ($res->successful() && (int) $res->json('code', -1) === 0) {
            return ['ok' => true, 'message' => 'O TikTok recebeu o evento de teste. Confira em Gerenciador de eventos → Eventos de teste.'];
        }

        return ['ok' => false, 'message' => 'O TikTok recusou: '.mb_substr((string) $res->json('message', 'resposta inesperada'), 0, 200)];
    }

    /** O endpoint de validação do GA4 confere o formato do evento e o ID, mas não a chave secreta. */
    private function ga4(): array
    {
        $id = config('marketing.ga4_id');
        $secret = config('marketing.ga4_api_secret');
        if (! $id || ! $secret) {
            return ['ok' => false, 'message' => 'Preencha o ID da métrica e a chave secreta do Measurement Protocol.'];
        }
        $res = Http::acceptJson()->timeout(15)
            ->post('https://www.google-analytics.com/debug/mp/collect?'.http_build_query(['measurement_id' => $id, 'api_secret' => $secret]), [
                'client_id' => '123456789.987654321',
                'events' => [['name' => 'page_view', 'params' => ['page_location' => self::TEST_URL, 'debug_mode' => true]]],
            ]);
        $problems = collect($res->json('validationMessages', []))->pluck('description')->filter()->implode(' ');
        if ($res->successful() && $problems === '') {
            return ['ok' => true, 'message' => 'O Google aceitou o formato do evento. A chave secreta só se confirma no DebugView do Analytics quando houver eventos reais.'];
        }

        return ['ok' => false, 'message' => 'O Google apontou: '.mb_substr($problems ?: 'resposta inesperada', 0, 200)];
    }
}
