<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
    // Ônibus (onibus.), Rádio (radio.), Notícias (noticias.), Imóveis (imoveis.), Gambiras (gambiras.), Carangos (carangos.), Cultura (cultura.), Profissionais (profissionais.), Cursos (cursos.), Eventos (eventos.), Política (politica.) e Motorista (motorista.daquebrada.app.br)
    'allowed_origins' => array_values(array_filter(array_map('trim', [...explode(',', (string) env('FRONTEND_URL', 'http://127.0.0.1:5173')), ...explode(',', (string) env('RADIO_FRONTEND_URL', 'http://127.0.0.1:5174')), ...explode(',', (string) env('NEWS_FRONTEND_URL', 'http://127.0.0.1:5175')), ...explode(',', (string) env('REALESTATE_FRONTEND_URL', 'http://127.0.0.1:5176')), ...explode(',', (string) env('GAMBIRAS_FRONTEND_URL', 'http://127.0.0.1:5177')), ...explode(',', (string) env('CARANGOS_FRONTEND_URL', 'http://127.0.0.1:5178')), ...explode(',', (string) env('CULTURA_FRONTEND_URL', 'http://127.0.0.1:5179')), ...explode(',', (string) env('PROFISSIONAIS_FRONTEND_URL', 'http://127.0.0.1:5180')), ...explode(',', (string) env('CURSOS_FRONTEND_URL', 'http://127.0.0.1:5181')), ...explode(',', (string) env('EVENTOS_FRONTEND_URL', 'http://127.0.0.1:5182')), ...explode(',', (string) env('POLITICA_FRONTEND_URL', 'http://127.0.0.1:5183')), ...explode(',', (string) env('MOTORISTA_FRONTEND_URL', 'http://127.0.0.1:5184')), ...explode(',', (string) env('MARCENEIRO_FRONTEND_URL', 'http://127.0.0.1:5185')), ...explode(',', (string) env('HUB_FRONTEND_URL', 'http://127.0.0.1:5190')), ...explode(',', (string) env('BARBEIROS_FRONTEND_URL', 'http://127.0.0.1:5191')), ...explode(',', (string) env('BOTECOS_FRONTEND_URL', 'http://127.0.0.1:5192')), ...explode(',', (string) env('MECANICOS_FRONTEND_URL', 'http://127.0.0.1:5193')), ...explode(',', (string) env('TV_FRONTEND_URL', 'http://127.0.0.1:5194')), ...explode(',', (string) env('DELIVERY_FRONTEND_URL', 'http://127.0.0.1:5195'))]))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Content-Type', 'Authorization', 'Accept', 'X-Requested-With', 'X-Socket-ID', 'X-Device-Id'],
    'exposed_headers' => [],
    'max_age' => 3600,
    'supports_credentials' => true,
];
