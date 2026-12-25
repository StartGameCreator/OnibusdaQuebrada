<?php

namespace App\Domains\Carangos\Services;

use App\Domains\Carangos\Models\CarBrand;
use App\Domains\Carangos\Models\CarListing;
use App\Domains\Carangos\Support\CarCatalog;
use App\Domains\Carangos\Support\VehicleModels;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Consulta à Tabela FIPE pela "Fipe API v2" (serviço de terceiros: a FIPE não tem API oficial).
 *
 * A tabela muda uma vez por mês, então cada resposta fica guardada até sair a referência seguinte.
 * O provedor também guarda cada endereço por até 24 dias: por isso todo pedido leva o mês de
 * referência, e a lista de meses leva o dia. Sem isso, o preço do mês passado passaria por atual.
 * O provedor limita as consultas por dia: há um teto próprio, e depois de uma falha as consultas
 * param por alguns minutos. Sem resposta, vale a última guardada, que leva o próprio mês de
 * referência. Nenhum preço é inventado: sem dado, a página não mostra valor.
 */
class FipeClient
{
    private const TYPES = ['car' => 'cars', 'motorcycle' => 'motorcycles', 'truck' => 'trucks', 'van' => 'cars'];

    /** Ano que a FIPE usa para veículo 0 km. */
    private const ZERO_KM = '32000';

    /** A última resposta veio da cópia guardada porque o provedor não respondeu. */
    private bool $stale = false;

    public function enabled(): bool
    {
        return (bool) config('onibus.carangos.fipe_enabled');
    }

    private function unavailable(): TrackingException
    {
        return new TrackingException('fipe_unavailable', 'A Tabela FIPE não respondeu agora. Tente mais tarde.', 503);
    }

    private function notFound(): TrackingException
    {
        return new TrackingException('fipe_not_found', 'A Tabela FIPE não tem esse veículo.', 404);
    }

    private function get(string $path): array
    {
        if (! $this->enabled()) {
            throw new TrackingException('fipe_disabled', 'A consulta à Tabela FIPE está desligada neste portal.', 503);
        }
        $key = 'fipe:data:'.sha1($path);
        $saved = Cache::get($key);
        $reference = $this->reference();
        // Sem saber a referência atual, a resposta guardada continua valendo
        if ($saved && ($reference === null || $saved['reference'] === $reference)) {
            return $saved['data'] ?? throw $this->notFound();
        }
        try {
            $data = $this->fetch($path, $reference === null ? [] : ['reference' => $reference]);
        } catch (TrackingException $e) {
            if ($e->status === 404) {
                Cache::put($key, ['reference' => $reference, 'data' => null], now()->addDay());
            } elseif ($saved && $saved['data'] !== null) {
                $this->stale = true;

                return $saved['data'];
            }
            throw $e;
        }
        Cache::put($key, ['reference' => $reference, 'data' => $data], now()->addDays(120));

        return $data;
    }

    /** Código do mês de referência mais recente, conferido a cada 6 horas. */
    private function reference(): ?string
    {
        if ($code = Cache::get('fipe:reference')) {
            return $code;
        }
        try {
            $code = collect($this->fetch('/references', ['d' => now()->format('Ymd')]))->max(fn ($r) => (int) ($r['code'] ?? 0));
        } catch (TrackingException) {
            return Cache::get('fipe:reference:last');
        }
        if (! $code) {
            return Cache::get('fipe:reference:last');
        }
        Cache::put('fipe:reference', (string) $code, now()->addHours(6));
        Cache::put('fipe:reference:last', (string) $code, now()->addDays(120));

        return (string) $code;
    }

    private function fetch(string $path, array $query): array
    {
        if (Cache::has('fipe:pause')) {
            throw $this->unavailable();
        }
        $count = 'fipe:calls:'.now()->format('Ymd');
        Cache::add($count, 0, now()->addDays(2));
        if (Cache::increment($count) > (int) config('onibus.carangos.fipe_daily_limit')) {
            throw $this->unavailable();
        }
        $url = rtrim((string) config('onibus.carangos.fipe_api_url'), '/');
        $req = Http::connectTimeout(3)->timeout(6)->acceptJson();
        if ($token = config('onibus.carangos.fipe_api_token')) {
            // O fipe.api.br usa Bearer; o fipe.parallelum.com.br, cabeçalho próprio
            $req = parse_url($url, PHP_URL_HOST) === 'fipe.api.br' ? $req->withToken($token) : $req->withHeaders(['X-Subscription-Token' => $token]);
        }
        try {
            $res = $req->get($url.$path, $query);
        } catch (Throwable $e) {
            report($e);
            Cache::put('fipe:pause', true, now()->addMinutes(2));
            throw $this->unavailable();
        }
        if ($res->status() === 404) {
            throw $this->notFound();
        }
        if (! $res->ok() || ! is_array($res->json()) || $res->json() === []) {
            Cache::put('fipe:pause', true, now()->addMinutes($res->status() === 429 ? 30 : 2));
            throw $this->unavailable();
        }

        return $res->json();
    }

    private function t(string $type): string
    {
        return self::TYPES[$type] ?? throw new TrackingException('invalid_type', 'Tipo de veículo inválido.');
    }

    /** @return list<array{code: string, name: string}> */
    private function options(string $path): array
    {
        return array_values(array_map(fn ($o) => [
            'code' => (string) ($o['code'] ?? ''),
            'name' => preg_replace('/^'.self::ZERO_KM.'\b/', '0 km', (string) ($o['name'] ?? '')),
        ], $this->get($path)));
    }

    public function brands(string $type): array
    {
        return $this->options("/{$this->t($type)}/brands");
    }

    public function models(string $type, string $brand): array
    {
        return $this->options("/{$this->t($type)}/brands/{$brand}/models");
    }

    /**
     * Modelos de uma marca do portal, cada um com as versões da FIPE. Sem tipo, junta os tipos da marca.
     * Lista vazia se a FIPE não tiver a marca, estiver desligada ou não responder: a tela aceita digitar.
     *
     * @return list<array{name: string, versions: list<array{code: string, brand: string, name: string}>}>
     */
    public function catalog(CarBrand $brand, ?string $type): array
    {
        $types = array_unique(array_map(fn ($t) => $t === 'van' ? 'car' : $t, $type ? [$type] : ($brand->types ?? [])));
        $out = [];
        try {
            foreach ($types as $t) {
                $rows = [];
                foreach (VehicleModels::brandCodes($brand->slug, $this->brands($t)) as $code) {
                    $rows = [...$rows, ...array_map(fn ($m) => [...$m, 'brand' => $code], $this->models($t, $code))];
                }
                $out = [...$out, ...VehicleModels::group($t, $rows)];
            }
        } catch (TrackingException) {
            return $out;
        }

        return $out;
    }

    public function years(string $type, string $brand, string $model): array
    {
        return $this->options("/{$this->t($type)}/brands/{$brand}/models/{$model}/years");
    }

    public function price(string $type, string $brand, string $model, string $year): array
    {
        return $this->shape($this->get("/{$this->t($type)}/brands/{$brand}/models/{$model}/years/{$year}"));
    }

    /** Valor de referência de um anúncio pelo código FIPE (null se não achar ou se houver dúvida de qual é). */
    public function forListing(CarListing $l): ?array
    {
        if (! $this->enabled() || ! $l->fipe_code) {
            return null;
        }
        try {
            return $this->lookup($l);
        } catch (TrackingException) {
            return null;
        }
    }

    private function lookup(CarListing $l): ?array
    {
        $base = "/{$this->t($l->type)}/{$l->fipe_code}/years";
        $year = $this->listingYear($l, $base);
        $r = $year ? $this->shape($this->get("{$base}/{$year}")) : null;

        return $r && $r['price_cents'] ? $r : null;
    }

    /**
     * Guarda no anúncio o valor do mês, usado nos cartões (a busca nunca consulta o provedor).
     * Devolve false se o provedor não respondeu: o anúncio fica como estava e é tentado depois.
     */
    public function refresh(CarListing $l): bool
    {
        if (! $this->enabled() || ! $l->fipe_code || ! ($reference = $this->reference())) {
            return false;
        }
        $this->stale = false;
        try {
            $r = $this->lookup($l);
        } catch (TrackingException $e) {
            if ($e->status !== 404) {
                return false;
            }
            $r = null;
        }
        if ($this->stale) {
            return false;
        }
        // Não é edição do anunciante: não mexe em updated_at
        CarListing::withoutTimestamps(fn () => $l->update(['fipe_price_cents' => $r['price_cents'] ?? null, 'fipe_month' => $r['reference_month'] ?? null, 'fipe_reference' => $reference]));

        return true;
    }

    /** Atualiza os anúncios no ar que ainda não têm o valor da tabela atual. Para na primeira falha do provedor. */
    public function refreshPublished(int $limit = 200): int
    {
        if (! $this->enabled() || ! CarListing::published()->whereNotNull('fipe_code')->exists() || ! ($reference = $this->reference())) {
            return 0;
        }
        $done = 0;
        $rows = CarListing::published()->whereNotNull('fipe_code')
            ->where(fn ($w) => $w->whereNull('fipe_reference')->orWhere('fipe_reference', '!=', $reference))->orderBy('id')->limit($limit)->get();
        foreach ($rows as $l) {
            if (! $this->refresh($l)) {
                break;
            }
            $done++;
        }

        return $done;
    }

    private function listingYear(CarListing $l, string $base): ?string
    {
        $want = $l->condition === 'new' ? self::ZERO_KM : (string) $l->year_model;
        if ($l->fipe_year && str_starts_with($l->fipe_year, $want.'-')) {
            return $l->fipe_year;
        }
        $years = collect($this->options($base))->filter(fn ($y) => str_starts_with($y['code'], $want.'-'));
        if ($years->count() > 1) {
            $fuel = Str::ascii(CarCatalog::FUELS[$l->fuel] ?? '-');
            $years = $years->filter(fn ($y) => Str::contains(Str::ascii($y['name']), $fuel, true));
        }

        return $years->count() === 1 ? $years->first()['code'] : null;
    }

    private function shape(array $r): array
    {
        $price = str_replace(',', '.', preg_replace('/[^\d,]/', '', (string) ($r['price'] ?? '')));
        $year = $r['modelYear'] ?? null;

        return [
            'price_cents' => (int) round((float) $price * 100) ?: null,
            'reference_month' => isset($r['referenceMonth']) ? trim((string) $r['referenceMonth']) : null,
            'fipe_code' => $r['codeFipe'] ?? null,
            'model' => $r['model'] ?? null,
            'brand' => $r['brand'] ?? null,
            'year' => $year === null ? null : (int) $year,
            'zero_km' => (string) $year === self::ZERO_KM,
            'fuel' => $r['fuel'] ?? null,
        ];
    }
}
