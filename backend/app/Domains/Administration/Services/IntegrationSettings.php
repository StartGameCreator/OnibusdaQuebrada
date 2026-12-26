<?php

namespace App\Domains\Administration\Services;

use App\Domains\Administration\Models\IntegrationSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Chaves de integração (Google e marketing) editadas no painel do superadmin, no lugar do .env.
 *
 * O valor salvo no painel vale por cima do .env; apagar no painel volta a usar o .env. A aplicação acontece no boot
 * (AppServiceProvider) e antes de cada job, escrevendo no config() — assim todo código que já lê
 * config('services.google.*') continua igual (Socialite, Gemini/Meet, acesso de teste por senha que desliga quando
 * há GOOGLE_CLIENT_ID). O cache guarda só o texto criptografado; segredos nunca voltam inteiros pela API.
 */
class IntegrationSettings
{
    private const CACHE_KEY = 'integration_settings.v1';

    /**
     * chave => [config, variável do .env, segredo?, rótulo, regex de validação, grupo]
     * Grupo "google": tela Chaves do Google. Grupo "marketing": tela Integrações de marketing (MarketingCatalog
     * diz o provedor, a ajuda e se o valor vai aos navegadores). IDs públicos de tag (G-…, pixel) não são segredo.
     */
    public const KEYS = [
        'google_client_id' => ['services.google.client_id', 'GOOGLE_CLIENT_ID', false, 'ID do cliente OAuth', '/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/', 'google'],
        'google_client_secret' => ['services.google.client_secret', 'GOOGLE_CLIENT_SECRET', true, 'Chave secreta do cliente OAuth', '/^[A-Za-z0-9_-]{10,100}$/', 'google'],
        'google_maps_server_key' => ['services.google_maps.server_key', 'GOOGLE_MAPS_SERVER_KEY', true, 'Chave de servidor do Google Maps', '/^[A-Za-z0-9_-]{20,100}$/', 'google'],
        'google_maps_browser_key' => ['services.google_maps.browser_key', 'GOOGLE_MAPS_BROWSER_KEY', false, 'Chave de navegador do Google Maps', '/^[A-Za-z0-9_-]{20,100}$/', 'google'],
        'google_maps_map_id' => ['services.google_maps.map_id', 'GOOGLE_MAPS_MAP_ID', false, 'Map ID (estilo do mapa, opcional)', '/^[A-Za-z0-9_-]{4,100}$/', 'google'],

        // Marketing (ADR-089) — Google
        'mkt_ga4_id' => ['marketing.ga4_id', 'MKT_GA4_ID', false, 'Google Analytics 4 — ID da métrica', '/^G-[A-Z0-9]{4,15}$/', 'marketing'],
        'mkt_ga4_api_secret' => ['marketing.ga4_api_secret', 'MKT_GA4_API_SECRET', true, 'Google Analytics 4 — chave secreta do Measurement Protocol', '/^[A-Za-z0-9_-]{10,60}$/', 'marketing'],
        'mkt_gtm_id' => ['marketing.gtm_id', 'MKT_GTM_ID', false, 'Google Tag Manager — ID do contêiner', '/^GTM-[A-Z0-9]{4,12}$/', 'marketing'],
        'mkt_google_ads_id' => ['marketing.google_ads_id', 'MKT_GOOGLE_ADS_ID', false, 'Google Ads — ID da tag de conversão', '/^AW-[0-9]{6,15}$/', 'marketing'],
        'mkt_adsense_client' => ['services.adsense.client_id', 'ADSENSE_CLIENT_ID', false, 'Google AdSense — ID do editor', '/^ca-pub-[0-9]{10,20}$/', 'marketing'],
        'mkt_google_verification_file' => ['marketing.google_verification_file', 'MKT_GOOGLE_VERIFICATION_FILE', false, 'Search Console — nome do arquivo HTML de verificação', '/^google[0-9a-f]{10,32}\.html$/', 'marketing'],
        // Microsoft
        'mkt_clarity_id' => ['marketing.clarity_id', 'MKT_CLARITY_ID', false, 'Microsoft Clarity — ID do projeto', '/^[a-z0-9]{6,14}$/', 'marketing'],
        'mkt_uet_id' => ['marketing.uet_id', 'MKT_UET_ID', false, 'Microsoft Advertising — ID da tag UET', '/^[0-9]{5,12}$/', 'marketing'],
        'mkt_bing_site_auth' => ['marketing.bing_site_auth', 'MKT_BING_SITE_AUTH', false, 'Bing Webmaster — código do BingSiteAuth.xml', '/^[0-9A-Fa-f]{32}$/', 'marketing'],
        // Meta
        'mkt_meta_pixel_id' => ['marketing.meta_pixel_id', 'MKT_META_PIXEL_ID', false, 'Meta — ID do Pixel (conjunto de dados)', '/^[0-9]{10,20}$/', 'marketing'],
        'mkt_meta_capi_token' => ['marketing.meta_capi_token', 'MKT_META_CAPI_TOKEN', true, 'Meta — token da API de Conversões', '/^[A-Za-z0-9]{50,400}$/', 'marketing'],
        'mkt_meta_test_code' => ['marketing.meta_test_code', 'MKT_META_TEST_CODE', false, 'Meta — código de evento de teste', '/^TEST[0-9A-Z]{2,12}$/', 'marketing'],
        // TikTok
        'mkt_tiktok_pixel_id' => ['marketing.tiktok_pixel_id', 'MKT_TIKTOK_PIXEL_ID', false, 'TikTok — código do Pixel', '/^[A-Z0-9]{15,25}$/', 'marketing'],
        'mkt_tiktok_token' => ['marketing.tiktok_token', 'MKT_TIKTOK_TOKEN', true, 'TikTok — token da Events API', '/^[A-Za-z0-9]{20,100}$/', 'marketing'],
        'mkt_tiktok_test_code' => ['marketing.tiktok_test_code', 'MKT_TIKTOK_TEST_CODE', false, 'TikTok — código de evento de teste', '/^TEST[0-9A-Z]{2,12}$/', 'marketing'],
        // Outras redes
        'mkt_pinterest_tag_id' => ['marketing.pinterest_tag_id', 'MKT_PINTEREST_TAG_ID', false, 'Pinterest — ID da tag', '/^[0-9]{10,16}$/', 'marketing'],
        'mkt_linkedin_partner_id' => ['marketing.linkedin_partner_id', 'MKT_LINKEDIN_PARTNER_ID', false, 'LinkedIn — Insight Tag (partner ID)', '/^[0-9]{4,10}$/', 'marketing'],
        'mkt_x_pixel_id' => ['marketing.x_pixel_id', 'MKT_X_PIXEL_ID', false, 'X (Twitter) — ID do pixel', '/^[a-z0-9]{4,8}$/', 'marketing'],
        // Opções gerais (não são chaves)
        'mkt_sites' => ['marketing.sites', 'MKT_SITES', false, 'Sites que recebem as tags', '/^[a-z]+(,[a-z]+)*$/', 'marketing'],
        'mkt_paused' => ['marketing.paused', 'MKT_PAUSED', false, 'Pausar todas as tags', '/^[01]$/', 'marketing'],

        // Envio de vídeo da TV (/admin/tv, aba Configurações, ADR-105)
        'tv_bunny_library_id' => ['services.bunny_stream.library_id', 'BUNNY_STREAM_LIBRARY_ID', false, 'Número da biblioteca (Video Library ID)', '/^[0-9]{1,12}$/', 'tv'],
        'tv_bunny_cdn_host' => ['services.bunny_stream.cdn_host', 'BUNNY_STREAM_CDN_HOST', false, 'Endereço do CDN (CDN Hostname)', '/^(?=.{4,190}$)[a-z0-9-]+(\.[a-z0-9-]+)+$/', 'tv'],
        'tv_bunny_api_key' => ['services.bunny_stream.api_key', 'BUNNY_STREAM_API_KEY', true, 'Chave da biblioteca (API Key)', '/^[A-Za-z0-9-]{20,100}$/', 'tv'],
        'tv_bunny_read_key' => ['services.bunny_stream.read_key', 'BUNNY_STREAM_READ_KEY', true, 'Chave somente leitura (Read-Only API Key)', '/^[A-Za-z0-9-]{20,100}$/', 'tv'],

        // Marca do site central (tela Logo do site)
        'brand_logo_path' => ['onibus.brand.logo_path', 'BRAND_LOGO_PATH', false, 'Logo do site central', '/^brand\/[0-9a-f-]{36}\.webp$/', 'brand'],
        'brand_show_name' => ['onibus.brand.show_name', 'BRAND_SHOW_NAME', false, 'Mostrar o nome ao lado da logo', '/^[01]$/', 'brand'],
    ];

    /** Chaves de um grupo (google | marketing). */
    public static function keysOf(string $group): array
    {
        return array_keys(array_filter(self::KEYS, fn ($m) => $m[5] === $group));
    }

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
    public function describe(?string $group = null): array
    {
        $saved = IntegrationSetting::query()->get()->keyBy('key');
        $keys = $group ? array_intersect_key(self::KEYS, array_flip(self::keysOf($group))) : self::KEYS;

        return collect($keys)->map(function ($meta, $key) use ($saved) {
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
