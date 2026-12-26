<?php

return [

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    // Acesso de teste por e-mail e senha enquanto o Google não está configurado; depois, só superadmin (DevEmailLoginController).
    // Só os e-mails listados (separados por vírgula); a senha é definida no servidor com
    // php artisan auth:test-login-password. Desliga sozinho quando GOOGLE_CLIENT_ID é preenchido.
    'test_login' => ['emails' => env('TEST_LOGIN_EMAILS', '')],

    // Pagamentos (Fase 4). provider: asaas | sandbox (sandbox nunca é usado em produção)
    'payments' => ['provider' => env('PAYMENTS_PROVIDER', 'sandbox')],
    'asaas' => [
        'base_url' => env('ASAAS_BASE_URL', 'https://sandbox.asaas.com/api/v3'),
        'api_key' => env('ASAAS_API_KEY'),
        'webhook_token' => env('ASAAS_WEBHOOK_TOKEN'),
    ],

    // Google AdSense (publicidade programática). Aprovação do Google não é automática.
    'adsense' => ['client_id' => env('ADSENSE_CLIENT_ID')], // ex.: ca-pub-0000000000000000

    // WebRTC (chamadas de voz/vídeo, ADR-071). TURN próprio (coturn) é necessário em produção; prefira o segredo
    // compartilhado (credenciais temporárias) às credenciais fixas. WEBRTC_TURN_URL aceita várias URLs separadas por vírgula.
    'webrtc' => [
        'enabled' => (bool) env('WEBRTC_ENABLED', false),
        'stun' => env('WEBRTC_STUN_URL', 'stun:stun.l.google.com:19302'),
        'turn_secret' => env('WEBRTC_TURN_SECRET'),
        'turn_ttl' => (int) env('WEBRTC_TURN_TTL', 3600),
        'turn_url' => env('WEBRTC_TURN_URL'),
        'turn_username' => env('WEBRTC_TURN_USERNAME'),
        'turn_credential' => env('WEBRTC_TURN_CREDENTIAL'),
    ],

    // Web Push (VAPID) — PENDENTE: gerar chaves (ex.: npx web-push generate-vapid-keys)
    'webpush' => [
        'subject' => env('WEBPUSH_VAPID_SUBJECT', 'mailto:contato@daquebrada.app.br'),
        'public_key' => env('WEBPUSH_VAPID_PUBLIC_KEY'),
        'private_key' => env('WEBPUSH_VAPID_PRIVATE_KEY'),
    ],

    // Assistente de redação (Gemini API). O jornalista conecta a própria conta Google (OAuth)
    // ou informa a própria chave de API do AI Studio. Nenhuma chave da plataforma é usada.
    'gemini' => [
        'model' => env('GEMINI_MODEL', 'gemini-3.7-flash'),
        // Escopos pedidos ao conectar a conta Google (o guia oficial usa estes dois)
        'oauth_scopes' => array_values(array_filter(array_map('trim', explode(',', (string) env('GEMINI_OAUTH_SCOPES', 'https://www.googleapis.com/auth/generative-language.retriever,https://www.googleapis.com/auth/cloud-platform'))))),
        // Projeto do Google Cloud cobrado/contado nas chamadas OAuth (cabeçalho x-goog-user-project); vazio = projeto do cliente OAuth
        'quota_project' => env('GEMINI_QUOTA_PROJECT'),
        'daily_limit' => (int) env('GEMINI_DAILY_LIMIT_PER_USER', 80),
        // Modos permitidos: google_oauth, api_key
        'modes' => array_values(array_filter(array_map('trim', explode(',', (string) env('GEMINI_MODES', 'google_oauth,api_key'))))),
    ],

    // Reuniões da redação: Google Agenda cria o evento com Google Meet e envia os convites
    // Google Maps Platform (Motorista da Quebrada): chave de servidor para Rotas, Places e Geocoding.
    // A chave do navegador (mapa, restrita ao domínio) vai ao motorista-web pela API (/motorista/catalog).
    // Todas podem ser editadas pelo superadmin no painel (Admin → Chaves do Google), que vale por cima do .env.
    // YouTube Data API v3 (chave de servidor): confere se a transmissão da TV está mesmo no ar. Vazia = a equipe confirma
    'youtube' => ['key' => env('YOUTUBE_API_KEY')],

    // Bunny Stream (ADR-105): recebe os vídeos enviados pelo painel da TV e entrega em HLS. Vazio = envio de arquivo desligado
    'bunny_stream' => ['library_id' => env('BUNNY_STREAM_LIBRARY_ID'), 'api_key' => env('BUNNY_STREAM_API_KEY'), 'read_key' => env('BUNNY_STREAM_READ_KEY'), 'cdn_host' => env('BUNNY_STREAM_CDN_HOST')],

    'google_maps' => [
        'server_key' => env('GOOGLE_MAPS_SERVER_KEY'),
        'browser_key' => env('GOOGLE_MAPS_BROWSER_KEY'),
        'map_id' => env('GOOGLE_MAPS_MAP_ID'),
        'region' => 'br',
        'language' => 'pt-BR',
    ],

    // Mercado Pago (Motorista da Quebrada): cada motorista liga a própria conta por OAuth.
    // WhatsApp (ADR-069/071): conector da Cloud API da Meta pronto, não testado. Os modelos precisam estar aprovados no provedor, com uma variável {{1}}.
    'whatsapp' => [
        'provider' => env('WHATSAPP_PROVIDER', ''),             // '' (desligado) | meta_cloud
        'meta' => [
            'token' => env('WHATSAPP_META_TOKEN'),               // token de usuário do sistema (Meta Business)
            'phone_number_id' => env('WHATSAPP_META_PHONE_NUMBER_ID'),
            'version' => env('WHATSAPP_META_GRAPH_VERSION', 'v23.0'),
        ],
        'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'pt_BR'),
        'templates' => array_filter([
            'mc.order' => env('WHATSAPP_TPL_MC_ORDER'),
            'mc.visit' => env('WHATSAPP_TPL_MC_VISIT'),
            'mc.quote' => env('WHATSAPP_TPL_MC_QUOTE'),
            'mc.rfq' => env('WHATSAPP_TPL_MC_RFQ'),
            'mc.rfq_result' => env('WHATSAPP_TPL_MC_RFQ_RESULT'),
            'mc.plan' => env('WHATSAPP_TPL_MC_PLAN'),
        ]),
    ],

    'mercadopago' => [
        'client_id' => env('MERCADOPAGO_CLIENT_ID'),
        'client_secret' => env('MERCADOPAGO_CLIENT_SECRET'),
        'redirect_uri' => env('MERCADOPAGO_REDIRECT_URI'),
        // Marceneiros (ADR-066): retorno do OAuth das marcenarias e assinatura secreta dos webhooks (Suas integrações › Webhooks)
        'marcenaria_redirect_uri' => env('MARCENARIA_MP_REDIRECT_URI'),
        // Barbeiros (ADR-088): retorno do OAuth das barbearias (https://api.daquebrada.app.br/api/v1/barbeiros/mercadopago/retorno)
        'barbearia_redirect_uri' => env('BARBEARIA_MP_REDIRECT_URI'),
        // Delivery Food (ADR-107): retorno do OAuth das lojas (https://api.daquebrada.app.br/api/v1/delivery/mercadopago/retorno)
        'delivery_redirect_uri' => env('DELIVERY_MP_REDIRECT_URI'),
        // conta da PRÓPRIA plataforma (recarga de carteira e planos, ADR-071): credenciais de produção da aplicação
        'platform_access_token' => env('MERCADOPAGO_PLATFORM_ACCESS_TOKEN'),
        'platform_user_id' => env('MERCADOPAGO_PLATFORM_USER_ID'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
    ],

    // Loja do Barbeiros da Quebrada na Nuvemshop (ADR-088). App criado no Portal de Parceiros; o token sai da instalação (OAuth).
    'nuvemshop' => [
        'app_id' => env('NUVEMSHOP_APP_ID'),
        'client_secret' => env('NUVEMSHOP_CLIENT_SECRET'),
        'api_base' => env('NUVEMSHOP_API_BASE', 'https://api.nuvemshop.com.br/2025-03'),
        'user_agent' => env('NUVEMSHOP_USER_AGENT'),
    ],

    'google_meet' => [
        'scopes' => array_values(array_filter(array_map('trim', explode(',', (string) env('GOOGLE_MEET_SCOPES', 'https://www.googleapis.com/auth/calendar.events'))))),
        'timezone' => env('GOOGLE_MEET_TIMEZONE', 'America/Sao_Paulo'),
    ],
];
