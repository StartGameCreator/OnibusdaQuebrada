<?php

namespace App\Domains\Marketing\Services;

use App\Domains\Administration\Services\IntegrationSettings;
use App\Domains\Marketing\Support\MarketingCatalog;

/**
 * O que cada site recebe para carregar no navegador (só IDs públicos, separados por categoria de consentimento) e
 * os arquivos de verificação de propriedade (Google HTML e BingSiteAuth.xml). Lê do config(), onde o
 * IntegrationSettings já aplicou o que foi salvo no painel. Tokens de servidor nunca saem daqui.
 */
class MarketingTags
{
    /** Sites que recebem as tags (lista vazia no painel/.env = todos). */
    public function sites(): array
    {
        $raw = trim((string) config('marketing.sites'));
        if ($raw === '') {
            return array_keys(MarketingCatalog::SITES);
        }

        return array_values(array_intersect(array_keys(MarketingCatalog::SITES), explode(',', $raw)));
    }

    public function paused(): bool
    {
        return (string) config('marketing.paused') === '1';
    }

    /** Configuração pública de um site: {active, analytics: {...}, marketing: {...}}. */
    public function forSite(string $site): array
    {
        $active = ! $this->paused() && in_array($site, $this->sites(), true);
        $out = ['site' => $site, 'active' => false, 'analytics' => (object) [], 'marketing' => (object) []];
        if (! $active) {
            return $out;
        }
        $groups = ['analytics' => [], 'marketing' => []];
        foreach (MarketingCatalog::FIELDS as $key => [, $public, $category, $name]) {
            // AdSense só existe nos espaços do app do Ônibus (AdSlot); nos outros sites não há onde exibir
            if (! $public || ! $category || ($name === 'adsense' && $site !== 'onibus')) {
                continue;
            }
            $value = $this->value($key);
            if ($value !== null) {
                $groups[$category][$name] = $value;
            }
        }
        $out['active'] = $groups['analytics'] !== [] || $groups['marketing'] !== [];
        $out['analytics'] = (object) $groups['analytics'];
        $out['marketing'] = (object) $groups['marketing'];

        return $out;
    }

    /** Conteúdo do arquivo de verificação pedido, ou null (404) se não for um dos configurados. */
    public function verificationFile(string $file): ?array
    {
        $google = $this->value('mkt_google_verification_file');
        if ($google !== null && hash_equals($google, $file)) {
            return ['text/html; charset=utf-8', "google-site-verification: {$google}"];
        }
        $bing = $this->value('mkt_bing_site_auth');
        if ($bing !== null && $file === 'BingSiteAuth.xml') {
            return ['application/xml; charset=utf-8', '<?xml version="1.0"?>'."\n<users>\n\t<user>".strtoupper($bing)."</user>\n</users>\n"];
        }

        return null;
    }

    /** Valor efetivo (painel ou .env) já validado pela regex do catálogo; inválido conta como vazio. */
    public function value(string $key): ?string
    {
        $meta = IntegrationSettings::KEYS[$key] ?? null;
        $value = $meta ? trim((string) config($meta[0])) : '';

        return $value !== '' && preg_match($meta[4], $value) ? $value : null;
    }
}
