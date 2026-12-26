<?php

namespace App\Domains\Marketing\Support;

/**
 * Catálogo das integrações de marketing (ADR-089): provedores, campos, onde pegar cada valor e em que categoria de
 * consentimento cada tag carrega. Os valores ficam em IntegrationSettings (grupo "marketing"), criptografados.
 *
 * Categorias de consentimento (LGPD): "analytics" = medição de audiência; "marketing" = anúncios, remarketing e
 * conversões. Sem consentimento, nada carrega. Tag Manager conta como marketing porque pode carregar qualquer coisa.
 */
final class MarketingCatalog
{
    /** Sites do ecossistema que podem receber as tags (mesmas chaves do ecosystem.ts). */
    public const SITES = [
        'hub' => 'Site central (daquebrada.app.br)',
        'onibus' => 'Ônibus da Quebrada',
        'radio' => 'Rádio da Quebrada',
        'noticias' => 'Notícias da Quebrada',
        'politica' => 'Política da Quebrada',
        'imoveis' => 'Imóveis da Quebrada',
        'gambiras' => 'Gambiras da Quebrada',
        'carangos' => 'Carangos da Quebrada',
        'cultura' => 'Cultura da Quebrada',
        'profissionais' => 'Profissionais da Quebrada',
        'cursos' => 'Cursos da Quebrada',
        'eventos' => 'Eventos da Quebrada',
        'motorista' => 'Motorista da Quebrada',
        'marceneiro' => 'Marceneiros da Quebrada',
        'barbeiros' => 'Barbeiros da Quebrada',
        'botecos' => 'Botecos da Quebrada',
        'mecanicos' => 'Mecânicos da Quebrada',
        'tv' => 'TV da Quebrada',
        'delivery' => 'Delivery Food da Quebrada',
    ];

    /**
     * Campo => [ajuda, valor público (vai ao navegador)?, categoria de consentimento|null, nome no JSON público|null].
     * "null" na categoria = não é tag de navegador (token de servidor, verificação, código de teste).
     */
    public const FIELDS = [
        'mkt_ga4_id' => ['Analytics → Administrador → Fluxos de dados → Web → "ID da métrica" (G-…). Um ID só mede todos os sites; desligue "Mudanças de página com base no histórico" na medição otimizada (o site já envia cada página).', true, 'analytics', 'ga4'],
        'mkt_ga4_api_secret' => ['Mesmo fluxo de dados → "Chaves secretas da API do Measurement Protocol" → Criar. Fica só no servidor, para eventos enviados pelo backend.', false, null, null],
        'mkt_gtm_id' => ['tagmanager.google.com → contêiner Web (GTM-…). Use só se precisar de tags extras: o que já está nesta tela não precisa ser repetido no GTM.', true, 'marketing', 'gtm'],
        'mkt_google_ads_id' => ['Google Ads → Metas → Conversões → Tag do Google → "ID da tag" (AW-…). Habilita remarketing e conversões.', true, 'marketing', 'google_ads'],
        'mkt_adsense_client' => ['AdSense → Conta → Informações da conta → "ID do editor" (ca-pub-…). Anúncios do AdSense só aparecem com consentimento e só fora da área operacional.', true, 'marketing', 'adsense'],
        'mkt_google_verification_file' => ['Search Console → Adicionar propriedade → Prefixo do URL → "Arquivo HTML": cole só o nome (google…html). O arquivo passa a existir em todos os sites. Melhor ainda: propriedade de Domínio com registro TXT no DNS (vale para todos os subdomínios).', false, null, null],
        'mkt_clarity_id' => ['clarity.microsoft.com → projeto → Configurações → Visão geral → "ID do projeto". Grava mapas de calor e sessões; campos de formulário ficam mascarados.', true, 'analytics', 'clarity'],
        'mkt_uet_id' => ['ads.microsoft.com → Ferramentas → Tags UET → "ID da tag". Conversões e remarketing do Bing.', true, 'marketing', 'uet'],
        'mkt_bing_site_auth' => ['bing.com/webmasters → Adicionar site → "Arquivo XML": abra o BingSiteAuth.xml e copie o código de 32 letras/números dentro de <user>. Ou importe direto do Search Console.', false, null, null],
        'mkt_meta_pixel_id' => ['Gerenciador de Eventos → Fontes de dados → seu conjunto de dados (Pixel) → ID numérico.', true, 'marketing', 'meta_pixel'],
        'mkt_meta_capi_token' => ['Gerenciador de Eventos → conjunto de dados → Configurações → API de Conversões → "Gerar token de acesso". Fica só no servidor.', false, null, null],
        'mkt_meta_test_code' => ['Gerenciador de Eventos → Eventos de teste → código TEST… Usado só pelo botão "Testar conexão".', false, null, null],
        'mkt_tiktok_pixel_id' => ['TikTok Ads → Ferramentas → Eventos → Web → seu Pixel → código (letras maiúsculas e números).', true, 'marketing', 'tiktok_pixel'],
        'mkt_tiktok_token' => ['Mesmo Pixel → Configurações → Events API → "Gerar token de acesso". Fica só no servidor.', false, null, null],
        'mkt_tiktok_test_code' => ['Pixel → Eventos de teste → código TEST… Usado só pelo botão "Testar conexão".', false, null, null],
        'mkt_pinterest_tag_id' => ['ads.pinterest.com → Anúncios → Conversões → Tag do Pinterest → ID da tag.', true, 'marketing', 'pinterest'],
        'mkt_linkedin_partner_id' => ['LinkedIn Campaign Manager → Dados da conta → Insight Tag → "Partner ID".', true, 'marketing', 'linkedin'],
        'mkt_x_pixel_id' => ['ads.x.com → Ferramentas → Gerenciador de eventos → Pixel do X → ID do pixel.', true, 'marketing', 'x_pixel'],
    ];

    /** Provedor => [nome, campos, links úteis]. Ordem da tela. */
    public const PROVIDERS = [
        'google' => ['Google', ['mkt_ga4_id', 'mkt_ga4_api_secret', 'mkt_gtm_id', 'mkt_google_ads_id', 'mkt_adsense_client', 'mkt_google_verification_file'], [
            ['Analytics', 'https://analytics.google.com/'], ['Search Console', 'https://search.google.com/search-console'], ['Tag Manager', 'https://tagmanager.google.com/'],
            ['Google Ads', 'https://ads.google.com/'], ['AdSense', 'https://adsense.google.com/'], ['Merchant Center', 'https://merchants.google.com/'], ['Perfil da Empresa', 'https://business.google.com/'],
        ]],
        'microsoft' => ['Microsoft', ['mkt_clarity_id', 'mkt_uet_id', 'mkt_bing_site_auth'], [
            ['Clarity', 'https://clarity.microsoft.com/'], ['Bing Webmaster', 'https://www.bing.com/webmasters'], ['Microsoft Advertising', 'https://ads.microsoft.com/'], ['Bing Places', 'https://www.bingplaces.com/'],
        ]],
        'meta' => ['Meta (Facebook e Instagram)', ['mkt_meta_pixel_id', 'mkt_meta_capi_token', 'mkt_meta_test_code'], [
            ['Gerenciador de Eventos', 'https://business.facebook.com/events_manager2'], ['Verificação de domínio', 'https://business.facebook.com/settings/owned-domains'], ['Gerenciador de Anúncios', 'https://adsmanager.facebook.com/'],
        ]],
        'tiktok' => ['TikTok', ['mkt_tiktok_pixel_id', 'mkt_tiktok_token', 'mkt_tiktok_test_code'], [
            ['TikTok Ads', 'https://ads.tiktok.com/'], ['Gerenciador de eventos', 'https://ads.tiktok.com/i18n/events_manager'],
        ]],
        'others' => ['Outras redes', ['mkt_pinterest_tag_id', 'mkt_linkedin_partner_id', 'mkt_x_pixel_id'], [
            ['Pinterest Ads', 'https://ads.pinterest.com/'], ['LinkedIn Campaign Manager', 'https://www.linkedin.com/campaignmanager/'], ['X Ads', 'https://ads.x.com/'],
        ]],
    ];

    /**
     * Registros TXT de verificação por DNS que valem para todos os subdomínios de uma vez (recomendado, porque os
     * sites são páginas montadas no navegador e os robôs de verificação não leem metatag colocada por JavaScript).
     */
    public const DNS_VERIFICATION = [
        ['Google Search Console', 'Propriedade de Domínio "daquebrada.app.br": o Google mostra um TXT google-site-verification=… para pôr na raiz do domínio.'],
        ['Bing Webmaster', 'Use "Importar do Google Search Console" depois que o Google estiver verificado, ou o TXT/CNAME que o Bing mostrar.'],
        ['Meta (domínio)', 'Configurações do negócio → Segurança da marca → Domínios → Adicionar → "Registro TXT de DNS" (facebook-domain-verification=…). Recomendado para os anúncios e conversões.'],
        ['Pinterest', 'Configurações → Contas reivindicadas → Sites → "Adicionar registro TXT".'],
    ];
}
