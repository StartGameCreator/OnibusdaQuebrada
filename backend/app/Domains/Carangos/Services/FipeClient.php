<?php

namespace App\Domains\Carangos\Services;

use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Consulta à Tabela FIPE por uma API de terceiros no formato da "FIPE API v2"
 * (rotas /{cars|motorcycles|trucks}/brands/...). INTEGRAÇÃO OPCIONAL E NÃO TESTADA:
 * sem FIPE_API_URL o portal simplesmente não mostra FIPE. Nenhum preço é inventado:
 * se a consulta falhar, a página não mostra valor de referência.
 */
class FipeClient
{
    private const TYPES = ['car' => 'cars', 'motorcycle' => 'motorcycles', 'truck' => 'trucks', 'van' => 'cars'];

    public function enabled(): bool
    {
        return filled(config('onibus.carangos.fipe_api_url'));
    }

    private function get(string $path): array
    {
        if (! $this->enabled()) {
            throw new TrackingException('fipe_disabled', 'A consulta à Tabela FIPE ainda não está ligada neste portal.', 503);
        }
        $ttl = now()->addHours((int) config('onibus.carangos.fipe_cache_hours', 24));

        return Cache::remember('fipe:'.sha1($path), $ttl, function () use ($path) {
            $req = Http::timeout(8)->acceptJson();
            if ($t = config('onibus.carangos.fipe_api_token')) {
                $req = $req->withHeaders(['X-Subscription-Token' => $t]);
            }
            try {
                $res = $req->get(rtrim((string) config('onibus.carangos.fipe_api_url'), '/').$path);
            } catch (Throwable $e) {
                report($e);
                throw new TrackingException('fipe_unavailable', 'A Tabela FIPE não respondeu agora. Tente mais tarde.', 503);
            }
            if (! $res->ok() || ! is_array($res->json())) {
                throw new TrackingException('fipe_unavailable', 'A Tabela FIPE não respondeu agora. Tente mais tarde.', 503);
            }

            return $res->json();
        });
    }

    private function t(string $type): string
    {
        return self::TYPES[$type] ?? throw new TrackingException('invalid_type', 'Tipo de veículo inválido.');
    }

    public function brands(string $type): array
    {
        return array_map(fn ($b) => ['code' => (string) ($b['code'] ?? ''), 'name' => (string) ($b['name'] ?? '')], $this->get('/'.$this->t($type).'/brands'));
    }

    public function models(string $type, string $brand): array
    {
        return array_map(fn ($b) => ['code' => (string) ($b['code'] ?? ''), 'name' => (string) ($b['name'] ?? '')], $this->get('/'.$this->t($type)."/brands/{$brand}/models"));
    }

    public function years(string $type, string $brand, string $model): array
    {
        return array_map(fn ($b) => ['code' => (string) ($b['code'] ?? ''), 'name' => (string) ($b['name'] ?? '')], $this->get('/'.$this->t($type)."/brands/{$brand}/models/{$model}/years"));
    }

    public function price(string $type, string $brand, string $model, string $year): array
    {
        return $this->shape($this->get('/'.$this->t($type)."/brands/{$brand}/models/{$model}/years/{$year}"));
    }

    /** Valor de referência de um anúncio pelo código FIPE e ano-modelo (null se não achar). */
    public function forListing(string $type, ?string $fipeCode, int $yearModel): ?array
    {
        if (! $this->enabled() || ! $fipeCode || ! preg_match('/^\d{6}-\d$/', $fipeCode)) {
            return null;
        }
        try {
            $years = $this->get('/'.$this->t($type)."/{$fipeCode}/years");
            $year = collect($years)->first(fn ($y) => str_starts_with((string) ($y['code'] ?? ''), $yearModel.'-'));
            if (! $year) {
                return null;
            }

            return $this->shape($this->get('/'.$this->t($type)."/{$fipeCode}/years/{$year['code']}"));
        } catch (Throwable) {
            return null;
        }
    }

    private function shape(array $r): array
    {
        $cents = (int) round((float) str_replace(['R$', '.', ',', ' '], ['', '', '.', ''], (string) ($r['price'] ?? '0')) * 100);

        return [
            'price_cents' => $cents ?: null,
            'reference_month' => $r['referenceMonth'] ?? null,
            'fipe_code' => $r['codeFipe'] ?? null,
            'model' => $r['model'] ?? null,
            'brand' => $r['brand'] ?? null,
            'year' => $r['modelYear'] ?? null,
            'fuel' => $r['fuel'] ?? null,
        ];
    }
}
