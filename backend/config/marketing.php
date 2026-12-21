<?php

/*
 * Integrações de marketing (ADR-089). Tudo pode ser editado pelo superadmin em Admin → Integrações de marketing,
 * e o que for salvo lá vale por cima destes valores do .env (IntegrationSettings). IDs de tag/pixel são públicos
 * por natureza (vão ao navegador); tokens de API ficam só no servidor e nunca voltam inteiros pela API.
 * Nada carrega no navegador sem o consentimento de cookies da pessoa (LGPD).
 */
return [
    // Google
    'ga4_id' => env('MKT_GA4_ID'),
    'ga4_api_secret' => env('MKT_GA4_API_SECRET'),
    'gtm_id' => env('MKT_GTM_ID'),
    'google_ads_id' => env('MKT_GOOGLE_ADS_ID'),
    'google_verification_file' => env('MKT_GOOGLE_VERIFICATION_FILE'),
    // Microsoft
    'clarity_id' => env('MKT_CLARITY_ID'),
    'uet_id' => env('MKT_UET_ID'),
    'bing_site_auth' => env('MKT_BING_SITE_AUTH'),
    // Meta
    'meta_pixel_id' => env('MKT_META_PIXEL_ID'),
    'meta_capi_token' => env('MKT_META_CAPI_TOKEN'),
    'meta_test_code' => env('MKT_META_TEST_CODE'),
    'meta_graph_version' => env('META_GRAPH_VERSION', 'v26.0'),
    // TikTok
    'tiktok_pixel_id' => env('MKT_TIKTOK_PIXEL_ID'),
    'tiktok_token' => env('MKT_TIKTOK_TOKEN'),
    'tiktok_test_code' => env('MKT_TIKTOK_TEST_CODE'),
    // Outras redes
    'pinterest_tag_id' => env('MKT_PINTEREST_TAG_ID'),
    'linkedin_partner_id' => env('MKT_LINKEDIN_PARTNER_ID'),
    'x_pixel_id' => env('MKT_X_PIXEL_ID'),
    // Opções: sites que recebem as tags (vazio = todos) e pausa geral
    'sites' => env('MKT_SITES'),
    'paused' => env('MKT_PAUSED', '0'),
];
