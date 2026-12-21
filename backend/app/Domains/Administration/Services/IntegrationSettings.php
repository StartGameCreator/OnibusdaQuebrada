<?php

namespace App\Domains\Administration\Services;

use App\Domains\Administration\Models\IntegrationSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Chaves do Google editadas no painel do superadmin, no lugar do .env.
 *
 * O valor salvo no painel vale por cima do .env; apagar no painel volta a usar o .env. A aplicação acontece no boot
 * (AppServiceProvider) e antes de cada job, escrevendo no config() — assim todo código que já lê
 * config('services.google.*') continua igual (Socialite, Gemini/Meet, acesso de teste por senha que desliga quando
 * há GOOGLE_CLIENT_ID). O cache guarda só o texto criptografado; segredos nunca voltam inteiros pela API.
 */
class IntegrationSettings
{
    private const CACHE_KEY = 'integration_settings.v1';

    /** chave => [config, variável do .env, segredo?, rótulo, regex de validação] */
    public const KEYS = [
        'google_client_id' => ['services.google.client_id', 'GOOGLE_CLIENT_ID', false, 'ID do cliente OAuth', '/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/'],
        'google_client_secret' => ['services.google.client_secret', 'GOOGLE_CLIENT_SECRET', true, 'Chave secreta do cliente OAuth', '/^[A-Za-z0-9_-]{10,100}$/'],
        'google_maps_server_key' => ['services.google_maps.server_key', 'GOOGLE_MAPS_SERVER_KEY', true, 'Chave de servidor do Google Maps', '/^[A-Za-z0-9_-]{20,100}$/'],
        'google_maps_browser_key' => ['services.google_maps.browser_key', 'GOOGLE_MAPS_BROWSER_KEY', false, 'Chave de navegador do Google Maps', '/^[A-Za-z0-9_-]{20,100}$/'],
        'google_maps_map_id' => ['services.google_maps.map_id', 'GOOGLE_MAPS_MAP_ID', false, 'Map ID (estilo do mapa, opcional)', '/^[A-Za-z0-9_-]{4,100}$/'],
    ];

    /** Valores do .env, lidos uma vez antes de qualquer sobrescrita (para voltar a eles quando o painel apaga). */
    private static ?array $envDefaults = null;

    /** Escreve no config() o que está salvo no painel. Silencioso se o banco ainda não tem a tabela. */
    public static function apply(): void
    {
        self::$envDefaults ??= collect(self::KEYS)->map(fn ($k) => config($k[0]))->all();
        try {
            $raw = Cache::rememberForever(self::CACHE_KEY, fn () => Schema::hasTable('integration_settings')
                ? IntegrationSetting::query()->get()->mapWithKeys(fn ($s) => [$s->key => $s->getRawOriginal('value')])->all()
                : []);
        } catch (Throwable) {
            return; // sem banco/cache (instalação, build): fica o .env
        }
        foreach (self::KEYS as $key => [$path]) {
            $value = null;
            if (isset($raw[$key])) {
                try {
                    $value = Crypt::decryptString($raw[$key]);
                } catch (Throwable) {
                    $value = null; // APP_KEY trocada: ignora o valor salvo
                }
            }
            config([$path => filled($value) ? $value : self::$envDefaults[$key]]);
        }
    }

    /** Situação de cada chave para o painel: origem, e o valor só quando não é segredo (segredo vai mascarado). */
    public function describe(): array
    {
        $saved = IntegrationSetting::query()->get()->keyBy('key');

        return collect(self::KEYS)->map(function ($meta, $key) use ($saved) {
            [$path, $env, $secret, $label] = $meta;
            $row = $saved->get($key);
            $value = (string) config($path);
            $source = $row ? 'panel' : (filled(self::$envDefaults[$key] ?? config($path)) ? 'env' : 'none');

            return [
                'key' => $key, 'label' => $label, 'env' => $env, 'secret' => $secret, 'source' => $source,
                'configured' => $value !== '',
                'value' => $secret ? null : ($value !== '' ? $value : null),
                'hint' => $secret && $value !== '' ? '••••'.substr($value, -4) : null,
                'updated_at' => $row?->updated_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    /**
     * Salva as chaves enviadas (string não vazia) e apaga as listadas em $clear (volta ao .env).
     * Devolve as chaves que mudaram (nomes, nunca valores).
     */
    public function save(array $values, array $clear, ?int $userId): array
    {
        $changed = [];
        foreach ($values as $key => $value) {
            if (! isset(self::KEYS[$key]) || ! filled($value)) {
                continue;
            }
            IntegrationSetting::updateOrCreate(['key' => $key], ['value' => trim((string) $value), 'updated_by' => $userId]);
            $changed[] = $key;
        }
        foreach ($clear as $key) {
            if (isset(self::KEYS[$key]) && IntegrationSetting::where('key', $key)->delete()) {
                $changed[] = $key;
            }
        }
        Cache::forget(self::CACHE_KEY);
        self::apply();

        return array_values(array_unique($changed));
    }
}
