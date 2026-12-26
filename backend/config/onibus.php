<?php

$bbox = array_map('floatval', explode(',', (string) env('ONIBUS_OPERATION_BBOX', '-16.70,-48.60,-15.00,-46.90')));

return [

    'brand' => [
        'name' => 'Ônibus da Quebrada',
        'slogan' => 'Conectando pessoas e destinos.',
        // Logo do site central, editada em Admin → Logo do site (vazio = padrão do hub-web)
        'logo_path' => env('BRAND_LOGO_PATH'),
        'show_name' => env('BRAND_SHOW_NAME'),
    ],

    'frontend_url' => env('FRONTEND_URL', 'http://127.0.0.1:5173'),
    // Site central daquebrada.app.br (ADR-087): vitrine de todos os serviços e login central
    'hub_frontend_url' => env('HUB_FRONTEND_URL', 'http://127.0.0.1:5190'),

    // E-mail Google que recebe o papel de superadministrador no seed
    'superadmin_email' => env('ONIBUS_SUPERADMIN_EMAIL'),

    'tracking' => [
        // Intervalo recomendado ao aplicativo (segundos)
        'min_interval' => (int) env('ONIBUS_TRACKING_MIN_INTERVAL', 5),
        'max_interval' => (int) env('ONIBUS_TRACKING_MAX_INTERVAL', 15),

        // Validação de amostras
        'max_accuracy_m' => (float) env('ONIBUS_TRACKING_MAX_ACCURACY_M', 100),
        'max_speed_kmh' => (float) env('ONIBUS_TRACKING_MAX_SPEED_KMH', 120),
        'max_future_skew_s' => 30,
        'max_batch_size' => 120,
        'max_sample_age_s' => 6 * 3600, // amostras offline mais antigas que isso são descartadas

        // Área de operação: [sul, oeste, norte, leste]
        'operation_bbox' => [
            'south' => $bbox[0] ?? -16.70,
            'west' => $bbox[1] ?? -48.60,
            'north' => $bbox[2] ?? -15.00,
            'east' => $bbox[3] ?? -46.90,
        ],

        // Classificação de frescor exibida ao passageiro (segundos)
        'freshness' => [
            'live' => 30,
            'delayed' => 120,
        ],

        // Redis (`redis`) em produção; `memory` em testes
        'live_store' => env('ONIBUS_LIVE_STORE', 'redis'),
        'live_ttl' => (int) env('ONIBUS_TRACKING_LIVE_TTL', 300),

        'history_sample_seconds' => (int) env('ONIBUS_TRACKING_HISTORY_SAMPLE_SECONDS', 30),
        'history_retention_days' => (int) env('ONIBUS_POSITION_HISTORY_RETENTION_DAYS', 180),

        // Sessões sem nenhuma posição por este tempo são encerradas automaticamente (minutos)
        'session_idle_timeout_min' => 30,
    ],

    // Dados abertos da SEMOB-DF: linhas internas do DF (SemobTimetable)
    'semob' => [
        'wfs_url' => env('SEMOB_WFS_URL', 'https://geoserver.semob.df.gov.br/geoserver/ows'),
        'layers' => ['schedules' => 'semob:Horários das Linhas', 'lines' => 'semob:percuso das linhas'], // "percuso" é assim na SEMOB
    ],

    // Trajeto da linha montado com as viagens reais (RouteFromTracking)
    'route_from_tracking' => [
        'min_trips' => 3,        // viagens que precisam concordar
        'max_trips' => 20,       // as mais recentes
        'days' => 30,
        'min_length_m' => 2000,
        // Enquanto o sentido não tem trajeto, o histórico é gravado com mais detalhe (s), para as curvas saírem certas
        'sample_seconds' => 10,
    ],

    'stops' => [
        // Quanto tempo vale um "Estou no ponto" (minutos)
        'wait_ttl_min' => 20,
        // Abaixo deste número a contagem é mostrada em faixa ("1–2"), para não identificar ninguém
        'exact_count_from' => 3,
    ],

    'occurrences' => [
        // Registro e confirmação só com o veículo parado (km/h)
        'max_report_speed_kmh' => 5,
        // Relatos iguais nesta distância/tempo viram confirmação em vez de duplicata
        'dedupe_radius_m' => 250,
        'dedupe_window_min' => 30,
        // Confirmações de colegas para virar "confirmado"; descartes para remover
        'confirm_threshold' => 2,
        'dismiss_threshold' => 2,
        // Distância máxima da rota para alertar o motorista (m)
        'route_alert_radius_m' => 400,
    ],

    'onboard' => [
        // "Estou neste ônibus": distância máxima passageiro↔ônibus (m, somada à precisão do GPS)
        'max_distance_m' => 150,
        'ttl_min' => 90,
    ],

    'prediction' => [
        'default_speed_kmh' => 18,   // média urbana usada quando não há histórico
        'min_speed_kmh' => 8,
        'max_speed_kmh' => 50,
        'speed_window_min' => 10,    // janela da velocidade média recente
        'dwell_seconds' => 20,       // tempo médio de parada por ponto intermediário
        'uncertainty' => 0.25,       // faixa ±25% (mínimo 1 min)
        'max_off_route_m' => 300,
        'passed_tolerance_m' => 50,
    ],

    'terminals' => [
        // Cerca virtual do terminal/rodoviária para check-in/check-out automáticos (m)
        'geofence_radius_m' => 150,
        'exit_hysteresis_m' => 50,
        // Percursos fora desta faixa são descartados como ruído (s)
        'min_trip_s' => 120,
        'max_trip_s' => 6 * 3600,
    ],

    // Antivírus de anexos (ADR-071): clamd por socket. Vazio = desligado. Ex.: unix:///run/clamav/clamd.ctl
    'antivirus' => [
        'address' => env('CLAMAV_ADDRESS', ''),
        'timeout' => (float) env('CLAMAV_TIMEOUT', 15),
    ],

    'media' => [
        // Disco PRIVADO para mídias (local = storage/app/private; em produção, S3 sem acesso público)
        'disk' => env('ONIBUS_MEDIA_DISK', 'local'),
    ],

    'simulator' => [
        'enabled' => (bool) env('ONIBUS_SIMULATOR_ENABLED', false),
    ],

    'auth' => [
        'exchange_code_ttl' => 60,
    ],

    // Site da rádio (radio.daquebrada.app.br) — segundo frontend que usa esta mesma API
    'radio_frontend_url' => env('RADIO_FRONTEND_URL', 'http://127.0.0.1:5174'),

    // Portal de notícias (noticias.daquebrada.app.br) — reservado para o terceiro frontend
    'news_frontend_url' => env('NEWS_FRONTEND_URL', 'http://127.0.0.1:5175'),

    // Gambiras da Quebrada (gambiras.daquebrada.app.br) — classificados: compra, venda, troca e doação.
    // Veículos e imóveis NÃO entram (têm projetos próprios).
    'gambiras_frontend_url' => env('GAMBIRAS_FRONTEND_URL', 'http://127.0.0.1:5177'),
    'gambiras' => [
        'min_age' => 18,                                                  // vender e conversar exige maioridade declarada
        'listing_days' => (int) env('GAMBIRAS_LISTING_DAYS', 30),
        'bump_every_days' => 7,                                           // "subir anúncio" grátis
        'max_photos' => 12,
        'listings_per_day' => (int) env('GAMBIRAS_LISTINGS_PER_DAY', 15),
        'active_listings' => (int) env('GAMBIRAS_ACTIVE_LISTINGS', 60),
        'messages_per_minute' => 20,
        'new_chats_per_day' => 40,
        'approximate_radius_m' => 500,
        'review_price_over_cents' => 500000,                              // acima de R$ 5.000 vai para análise antes de publicar
        'new_account_days' => 3,                                          // conta nova + preço alto também vai para análise
        'photo_widths' => [320, 640, 1280],
    ],

    // Carangos da Quebrada (carangos.daquebrada.app.br) — compra e venda de carros, motos, caminhões e utilitários.
    // Particulares e revendas. Valores de destaque/planos vêm do banco (painel), nunca do código.
    'carangos_frontend_url' => env('CARANGOS_FRONTEND_URL', 'http://127.0.0.1:5178'),
    'carangos' => [
        'min_age' => 18,                                                  // anunciar exige maioridade declarada
        'listing_days' => (int) env('CARANGOS_LISTING_DAYS', 60),
        'max_photos' => 20,
        // Travas das fotos, ajustáveis pelo .env só para testes; o padrão vale em produção
        'min_photos' => max(1, (int) env('CARANGOS_MIN_PHOTOS', 3)),      // carro sem foto não vai ao ar
        'min_photo_px' => max(100, (int) env('CARANGOS_MIN_PHOTO_PX', 600)), // menor lado mínimo da foto
        'listings_per_day' => (int) env('CARANGOS_LISTINGS_PER_DAY', 10),
        'active_private' => (int) env('CARANGOS_ACTIVE_PRIVATE', 5),      // particular: poucos veículos ativos ao mesmo tempo
        'active_dealer' => (int) env('CARANGOS_ACTIVE_DEALER', 300),      // revenda com CNPJ conferido
        'leads_per_hour' => 10,
        'approximate_radius_m' => 800,
        'photo_widths' => [400, 800, 1600],
        // Preço muito abaixo do que se anuncia no próprio portal (mesma marca/modelo/ano) vai para análise
        'below_median_ratio' => 0.6,
        'median_min_samples' => 5,
        'new_account_days' => 7,
        // Tabela FIPE pela Fipe API v2 (serviço de terceiros; a FIPE não tem API oficial). FIPE_ENABLED=false esconde tudo.
        'fipe_enabled' => (bool) env('FIPE_ENABLED', true),
        'fipe_api_url' => env('FIPE_API_URL') ?: 'https://fipe.parallelum.com.br/api/v2',
        'fipe_api_token' => env('FIPE_API_TOKEN', ''),
        // Teto diário de consultas ao provedor, com folga sobre o limite dele (500 sem token, 1.000 com token gratuito)
        'fipe_daily_limit' => (int) (env('FIPE_DAILY_LIMIT') ?: (env('FIPE_API_TOKEN') ? 950 : 480)),
        // Agenda dos Antigos (eventos de carros e motos antigos)
        'event_max_photos' => 8,
        'events_per_day' => (int) env('CARANGOS_EVENTS_PER_DAY', 5),
        'event_max_days_ahead' => 400,
        'event_notify_chunk' => 500,
    ],

    // IBGE: API oficial de Localidades e Malhas (importador geo:ibge)
    'ibge' => [
        'api_url' => env('IBGE_API_URL', 'https://servicodados.ibge.gov.br'),
    ],

    // Cultura da Quebrada (cultura.daquebrada.app.br) — rede social da cultura independente:
    // catálogo de artistas, posts, grupos, shows, orçamentos (cachê informado pelo artista) e
    // projetos de incentivo com assessoria (preços do serviço só no banco).
    'cultura_frontend_url' => env('CULTURA_FRONTEND_URL', 'http://127.0.0.1:5179'),
    'profissionais_frontend_url' => env('PROFISSIONAIS_FRONTEND_URL', 'http://127.0.0.1:5180'),
    'cursos_frontend_url' => env('CURSOS_FRONTEND_URL', 'http://127.0.0.1:5181'),
    'eventos_frontend_url' => env('EVENTOS_FRONTEND_URL', 'http://127.0.0.1:5182'),
    'politica_frontend_url' => env('POLITICA_FRONTEND_URL', 'http://127.0.0.1:5183'),
    'motorista_frontend_url' => env('MOTORISTA_FRONTEND_URL', 'http://127.0.0.1:5184'),
    // App nativo do Motorista (React Native/Expo): o login Google volta por este endereço (esquema do app.config.ts)
    'motorista_app_return' => 'motoristadaquebrada://app',
    'marceneiro_frontend_url' => env('MARCENEIRO_FRONTEND_URL', 'http://127.0.0.1:5185'),
    'barbeiros_frontend_url' => env('BARBEIROS_FRONTEND_URL', 'http://127.0.0.1:5191'),

    'botecos_frontend_url' => env('BOTECOS_FRONTEND_URL', 'http://127.0.0.1:5192'),

    'mecanicos_frontend_url' => env('MECANICOS_FRONTEND_URL', 'http://127.0.0.1:5193'),

    // TV da Quebrada (ADR-103). O resto das configurações fica em tv_settings, editado no painel.
    'tv_frontend_url' => env('TV_FRONTEND_URL', 'http://127.0.0.1:5194'),

    'delivery_frontend_url' => env('DELIVERY_FRONTEND_URL', 'http://127.0.0.1:5195'),

    // Delivery Food da Quebrada (ADR-107). Limites operacionais; prazos ficam em dl_settings e valores comerciais em dl_plans e dl_commission_rules.
    'delivery' => [
        // Pagamento pelo site com a conta de cada loja: desligado até testar com contas de teste do Mercado Pago
        'checkout_enabled' => (bool) env('DELIVERY_CHECKOUT_ENABLED', false),
        'max_stores_per_owner' => 5,
        'max_team' => 40,
        'max_products' => 800,
        'max_couriers' => 60,
        'order_retention_days' => 730,       // depois disso os dados do cliente saem do pedido; valores ficam
    ],
    // Mecânicos da Quebrada (ADR-102). Limites operacionais, sem valor comercial.
    'mecanicos' => [
        // Teto de consultas pagas por dia à Places API (busca no cadastro e nota do Google). 0 desliga.
        'google_daily_limit' => (int) env('MECANICOS_GOOGLE_DAILY_LIMIT', 300),
        // Perfil da Empresa no Google: ligar só depois de o Google aprovar o acesso às APIs
        'business_profile_enabled' => (bool) env('MECANICOS_BUSINESS_PROFILE_ENABLED', false),
        'max_workshops_per_owner' => 5,
        'max_photos' => 40,
        'max_videos' => 20,
        'max_services' => 100,
        'max_team' => 20,
        'max_active_bookings' => 3,          // por telefone, na mesma oficina
        'booking_retention_days' => 730,     // depois disso os dados do cliente são apagados do agendamento
    ],
    // Botecos da Quebrada (ADR-100). Limites operacionais; preços de planos ficam em bt_plans.
    'botecos' => [
        'timezone' => env('BOTECOS_TIMEZONE', 'America/Sao_Paulo'),
        'photo_disk' => env('BOTECOS_PHOTO_DISK', env('REALESTATE_PHOTO_DISK', 'public')),
        'max_places_per_owner' => 5,
        'max_photos' => 24,
        'max_menu_items' => 200,
    ],
    // Barbeiros da Quebrada (ADR-088). Limites operacionais (não comerciais). Sinal online desligado até testar no sandbox.
    'barbearia' => [
        'checkout_enabled' => (bool) env('BARBEARIA_CHECKOUT_ENABLED', false),
        'timezone' => env('BARBEARIA_TIMEZONE', 'America/Sao_Paulo'),
        'photo_disk' => env('BARBEARIA_PHOTO_DISK', env('REALESTATE_PHOTO_DISK', 'public')),
        'max_shops_per_owner' => 3,
        'max_team' => 30,
        'max_photos' => 12,
        'max_active_bookings' => 3,
        'max_queue' => 40,
        'staff_max_discount_bp' => 1000,   // quem não é gerente dá até 10% de desconto no caixa
        'campaigns_per_month' => 4,
        'posts_per_day' => 10,
        'reports_to_hide' => 3,
    ],
    // Marceneiros da Quebrada (ADR-063). Limites operacionais; regras comerciais ficam em mc_settings.
    'marcenaria' => [
        // Checkout do Mercado Pago desligado até testar com credenciais reais (sandbox e produção)
        'checkout_enabled' => (bool) env('MARCENARIA_CHECKOUT_ENABLED', false),
        'platform_checkout_enabled' => (bool) env('MARCENARIA_PLATFORM_CHECKOUT_ENABLED', false),
        // PDV com Mercado Pago (Pix e maquininha Point pela API de Orders, ADR-075): desligado até testar com conta e maquininha reais
        'pos_mp_enabled' => (bool) env('MARCENARIA_POS_MP_ENABLED', false),
        // ERP 5B (ADR-079): fiscal preparado e desligado; só liga com biblioteca oficial instalada e homologação concluída
        'fiscal_enabled' => (bool) env('MARCENARIA_FISCAL_ENABLED', false),
        // provedor de assinatura eletrônica (vazio = só aceite eletrônico simples pelo link)
        'esign_provider' => env('MARCENARIA_ESIGN_PROVIDER'),
        'photo_widths' => [480, 960, 1600],
        'portfolio_media_default' => 30,      // quando o plano não define limite
        'quote_requests_per_day' => 5,        // padrão se o superadmin não definir
    ],
    // Motorista da Quebrada (ADR-059)
    'rides' => [
        'request_timeout_seconds' => 40,          // o motorista escolhido tem esse tempo para aceitar
        'search_radius_km' => 8,                  // motoristas mostrados ao passageiro
        'freight_radius_km' => 20,
        'driver_stale_seconds' => 90,             // sem sinal há mais que isso = some do radar
        'driver_ping_seconds' => 10,
        'max_online_hours' => 14,
        'avg_city_speed_kmh' => 24,               // estimativa sem Google
        'road_factor' => 1.35,                    // linha reta × fator quando não há rota do Google
        'arrival_radius_m' => 250,                // "cheguei" só perto da origem
        'requests_per_hour' => 20,
        'checkout_enabled' => false,              // pagamento pelo app desligado nesta fase
    ],
    // Eventos da Quebrada (ADR-056): coberturas de festas e agenda
    'events' => [
        'photo_widths' => [480, 960, 1600, 2400],                          // 2400 = "alta" para baixar
        'webp_quality' => (int) env('EVENTS_WEBP_QUALITY', 84),
        'max_upload_mb' => 25,
        'max_photos_per_coverage' => 800,
        'comments_per_minute' => 3,
        'removals_per_hour' => 10,
        'downloads_per_hour' => 120,
        'watermark' => env('EVENTS_WATERMARK', 'eventos.daquebrada.app.br'),
        'download_disk' => env('EVENTS_DOWNLOAD_DISK', 'local'),           // cache dos JPEGs com marca d'água
    ],

    // Profissionais da Quebrada (profissionais.daquebrada.app.br): limites técnicos. Preços e cobrança ficam no banco (pro_plans, pro_settings).
    'pros' => [
        'requests_per_day' => 5,
        'orders_per_day' => 10,
        'threads_per_day' => 15,
        'messages_per_minute' => 20,
        'reports_per_hour' => 20,
        'max_categories' => 8,
        'max_radius_km' => 80,                // raio máximo de atendimento e de aviso de pedido
        'max_notified' => 300,                // profissionais avisados por pedido
        'request_max_photos' => 6,
        'booking_lead_minutes' => 120,        // antecedência mínima para marcar horário
        'gps_max_km_from_city' => 60,
        'available_ping_seconds' => 60,       // "Estou disponível": o site manda a posição a cada X s (ou ao andar 150 m)
        'available_stale_minutes' => 10,      // sem posição nova por X min, fica indisponível
        'available_max_hours' => 12,          // depois de X h seguidas, pede para confirmar de novo         // GPS do cadastro precisa estar a até X km do centro do município escolhido
        'notify_chunk' => 500,
        'timezone' => 'America/Sao_Paulo',
        'photo_widths' => [400, 800, 1600],
    ],
    'cultura' => [
        'min_age' => 16,                                                  // participar da rede (16–17: sem cachê, sem orçamento, sem projeto)
        'post_max_photos' => 6,
        'posts_per_hour' => (int) env('CULTURA_POSTS_PER_HOUR', 12),
        'comments_per_minute' => 6,
        'bookings_per_day' => (int) env('CULTURA_BOOKINGS_PER_DAY', 10),
        'groups_per_day' => 2,
        'reports_per_hour' => 20,
        'max_links' => 20,
        'photo_widths' => [400, 800, 1600],

        // Prévia de compartilhamento (Open Graph): fonte Inter (OFL) em resources/fonts; App ID do Facebook é opcional
        'og_font_dir' => env('CULTURA_OG_FONT_DIR', resource_path('fonts')),
        'facebook_app_id' => env('CULTURA_FACEBOOK_APP_ID'),
        // Currículo: além de gov.br, edu.br, leg.br, jus.br, mp.br, def.br e ebc.com.br, aceitar links destes domínios (ex.: unb.br,ufg.br)
        'resume_extra_hosts' => env('CULTURA_RESUME_EXTRA_HOSTS', ''),

        // Notícias da cultura por RSS de sites oficiais (cultura:news). Só domínios desta lista.
        'news' => [
            'allowed_suffixes' => env('CULTURA_NEWS_ALLOWED_SUFFIXES', 'gov.br,leg.br,jus.br,mp.br,def.br,ebc.com.br'),
            'check_dns' => true,                     // recusa host que aponta para rede interna
            'max_bytes' => 3_145_728,
            'timeout' => 20,
            'min_interval' => 30,                    // minutos entre leituras da mesma fonte
            'max_items_per_fetch' => 50,
            'keep_days' => 365,
            'pause_after_failures' => 20,
            // Sugestões conferidas na página oficial de RSS do gov.br (gov.br/pt-br/rss/o-que-e). Não entram sozinhas:
            // a equipe testa e salva pelo painel.
            'suggested' => [
                ['name' => 'Gov.br: Cultura e Esporte', 'feed_url' => 'https://www.gov.br/pt-br/noticias/cultura-artes-historia-e-esportes/RSS',
                    'site_url' => 'https://www.gov.br/pt-br/noticias/cultura-artes-historia-e-esportes', 'scope' => 'federal',
                    'exclude_keywords' => ['futebol', 'esporte', 'esportes', 'atleta', 'atletas', 'olimpico', 'paralimpico', 'campeonato']],
            ],
        ],
    ],

    // Portal de imóveis (imoveis.daquebrada.app.br) — quarto frontend (imoveis-web/)
    'realestate_frontend_url' => env('REALESTATE_FRONTEND_URL', 'http://127.0.0.1:5176'),
    'realestate' => [
        'photo_disk' => env('REALESTATE_PHOTO_DISK', 'public'),          // fotos são públicas (anúncio publicado)
        'photo_widths' => [480, 960, 1600],                               // versões WebP geradas para cada foto
        'webp_quality' => (int) env('REALESTATE_WEBP_QUALITY', 82),       // 80–85: sem perda visível, bem menor que JPEG
        'max_photos' => 30,
        'max_upload_mb' => 15,
        'min_photo_px' => 600,                                            // menor lado mínimo, para não aceitar foto minúscula
        'listing_days' => (int) env('REALESTATE_LISTING_DAYS', 60),       // anúncio expira e pode ser renovado
        'approximate_radius_m' => 300,                                    // localização aproximada quando o anunciante não mostra o endereço
        'leads_per_hour' => 5,
        'listings_per_user' => (int) env('REALESTATE_LISTINGS_PER_USER', 20),
    ],

    'radio' => [
        'recover_after_minutes' => (int) env('RADIO_RECOVER_AFTER_MINUTES', 2),
        'recover_cooldown_minutes' => (int) env('RADIO_RECOVER_COOLDOWN_MINUTES', 10),
        'upload_max_mb' => (int) env('RADIO_UPLOAD_MAX_MB', 50),
        // Câmera do locutor no servidor de vídeo próprio (MediaMTX, ADR-092). Vazio = desligado.
        'video' => [
            'rtmp_url' => env('RADIO_VIDEO_RTMP_URL', ''),      // ex.: rtmp://radio.daquebrada.app.br:1935/live
            'hls_base' => env('RADIO_VIDEO_HLS_BASE', ''),      // ex.: https://radio.daquebrada.app.br/video/live
            'auth_token' => env('RADIO_VIDEO_AUTH_TOKEN', ''),  // segredo que o MediaMTX manda ao validar a chave
        ],
    ],

    // Messenger da Daquebrada: conversas 1:1 entre conexões aceitas (ver docs/MESSENGER.md)
    'messenger' => [
        'min_age' => (int) env('MESSENGER_MIN_AGE', 16),                 // idade mínima declarada; 16–17 = "teen" com regras extras
        'max_length' => 2000,
        'edit_minutes' => 15,                                            // janela para editar a própria mensagem
        'messages_per_minute' => 30,
        'invites_per_day' => ['adult' => 40, 'teen' => 10],
        'presence_ttl_seconds' => 150,                                   // sem sinal por mais que isso = offline
    ],

    // Saúde do Sistema (painel do superadmin). O agente do servidor (infrastructure/health-agent)
    // envia métricas da VPS, serviços e containers; sem token configurado, o recebimento fica desligado.
    // WhatsApp CRM (ADR-086): serviço Python em whatsapp-crm/ consulta pedidos por aqui. Gere com: openssl rand -hex 32
    'whatsapp_crm' => [
        'internal_token' => env('WHATSAPP_CRM_INTERNAL_TOKEN'),
        // Número público do atendimento (só dígitos com DDI, ex.: 5561999990000). Vazio = botões de WhatsApp escondidos.
        'public_number' => preg_replace('/\D+/', '', (string) env('WHATSAPP_CRM_PUBLIC_NUMBER', '')) ?: null,
    ],

    'system_health' => [
        'agent_token' => env('HEALTH_AGENT_TOKEN'),
        'app_version' => env('APP_VERSION'),                                           // ex.: hash do commit, definido no deploy                                    // gere com: openssl rand -hex 32
        'agent_stale_seconds' => (int) env('HEALTH_AGENT_STALE_SECONDS', 180),        // sem relatório há mais que isso = agente parado
        'history_days' => (int) env('HEALTH_HISTORY_DAYS', 14),
        'thresholds' => [                                                             // [atenção, crítico]
            'cpu_percent' => [80, 95],
            'memory_percent' => [85, 95],
            'swap_percent' => [50, 80],
            'disk_percent' => [80, 90],
            'load_per_core' => [1.5, 3.0],
            'db_latency_ms' => [100, 500],
            'redis_latency_ms' => [20, 100],
            'queue_pending' => [500, 5000],
            'failed_jobs_24h' => [1, 50],
            'cert_days_left' => [21, 7],                                              // menor é pior
        ],
        // Serviços esperados no servidor (nomes do systemd e do Supervisor)
        'expected_services' => array_filter(explode(',', (string) env('HEALTH_EXPECTED_SERVICES', 'nginx,postgresql,redis-server,supervisor,docker,cron'))),
        'expected_programs' => array_filter(explode(',', (string) env('HEALTH_EXPECTED_PROGRAMS', 'onibus-horizon,onibus-reverb,onibus-scheduler'))),
        'reverb_probe' => ['host' => env('REVERB_SERVER_HOST', '127.0.0.1'), 'port' => (int) env('REVERB_SERVER_PORT', 8080)],
        'log_max_bytes' => 2 * 1024 * 1024,                                           // lê só o fim de cada arquivo de log
        // Logs extras do servidor que o painel pode ler (precisam ser legíveis pelo usuário do PHP)
        'extra_logs' => array_filter(explode(',', (string) env('HEALTH_EXTRA_LOGS', '/var/log/onibus/horizon.log,/var/log/onibus/reverb.log,/var/log/onibus/scheduler.log'))),
    ],

    // Audiência da rádio: de onde vêm os ouvintes (app do ônibus, site da rádio, portal) e, com
    // consentimento, a região aproximada. Sem identificar o ouvinte.
    'radio_audience' => [
        'beat_seconds' => 60,                                                         // intervalo do "ainda ouvindo"
        'live_window_seconds' => 150,                                                 // conta como "ouvindo agora"
        'geohash_precision' => (int) env('RADIO_AUDIENCE_GEOHASH_PRECISION', 6),       // 6 ≈ 1,2 km × 0,6 km
        'min_cell_sessions' => (int) env('RADIO_AUDIENCE_MIN_CELL_SESSIONS', 3),       // não mostra células com menos sessões
        'max_municipality_km' => 80,                                                  // além disso, fica "fora da região"
        'raw_retention_days' => (int) env('RADIO_AUDIENCE_RAW_RETENTION_DAYS', 30),    // sessões brutas; agregados ficam
    ],

    // Salas de bate-papo do site da rádio
    'radio_chat' => [
        'min_age' => (int) env('RADIO_CHAT_MIN_AGE', 16),            // idade mínima declarada para escrever
        'auto_hide_reports' => (int) env('RADIO_CHAT_AUTO_HIDE_REPORTS', 3),
        'history' => 60,                                             // mensagens carregadas ao entrar
        // Palavras bloqueadas (separadas por vírgula). A lista real fica no .env, não no código.
        'blocked_words' => array_values(array_filter(array_map('trim', explode(',', (string) env('RADIO_CHAT_BLOCKED_WORDS', ''))))),
    ],
];
