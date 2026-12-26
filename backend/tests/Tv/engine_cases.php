<?php

use App\Domains\Tv\Engine\Audience;
use App\Domains\Tv\Engine\Guide;
use App\Domains\Tv\Engine\Source;
use App\Domains\Tv\Engine\TvError;

/** Casos feitos à mão dos motores da TV (ADR-103). Cada caso devolve a lista de falhas. */
$eq = fn ($got, $want) => $got === $want ? [] : ['esperado '.json_encode($want, JSON_UNESCAPED_UNICODE).', veio '.json_encode($got, JSON_UNESCAPED_UNICODE)];
$error = function (callable $fn) {
    try {
        $fn();

        return null;
    } catch (TvError $e) {
        return $e->key;
    }
};

// 8h às 9h = 28800 a 32400
return [
    'tv_grade_situacoes' => fn () => [...$eq(Guide::status(28799, 28800, 32400), 'scheduled'), ...$eq(Guide::status(28800, 28800, 32400), 'on_air'), ...$eq(Guide::status(32399, 28800, 32400), 'on_air'),
        ...$eq(Guide::status(32400, 28800, 32400), 'ended'), ...$eq(Guide::status(30000, 28800, 32400, true), 'cancelled')],
    'tv_grade_encostar_nao_e_conflito' => fn () => [...$eq(Guide::conflict([7 => [28800, 32400]], 32400, 36000), null), ...$eq(Guide::conflict([7 => [28800, 32400]], 25200, 28800), null)],
    'tv_grade_conflito' => fn () => [...$eq(Guide::conflict([7 => [28800, 32400]], 32399, 36000), 7), ...$eq(Guide::conflict([5 => [0, 100], 7 => [28800, 32400]], 20000, 40000), 7), ...$eq(Guide::conflict([7 => [28800, 32400]], 29000, 30000), 7)],
    // 8h10: 600 s de programa; vídeo de 5 min já acabou
    'tv_grade_ponto_do_video' => fn () => [...$eq(Guide::offset(29400, 28800, 32400, 3600), 600), ...$eq(Guide::offset(29400, 28800, 32400, 300), null), ...$eq(Guide::offset(29400, 28800, 32400, null), 600), ...$eq(Guide::offset(28000, 28800, 32400, 3600), null)],

    // O player diz 500 s, mas só 15 passaram no relógio (2 de folga)
    'tv_audiencia_tempo_nao_infla' => fn () => [...$eq(Audience::credit(500, 15), 17), ...$eq(Audience::credit(10, 15), 10), ...$eq(Audience::credit(500, 500), 60), ...$eq(Audience::credit(-5, 15), 0)],
    // 30 s; vídeo de 40 s vale com 20; sem duração, 30
    'tv_audiencia_visualizacao' => fn () => [...$eq(Audience::isView(29, 600), false), ...$eq(Audience::isView(30, 600), true), ...$eq(Audience::isView(20, 40), true), ...$eq(Audience::isView(19, 40), false), ...$eq(Audience::isView(29, null), false)],
    // 600 s: 95% = 570; precisa de 300 assistidos
    'tv_audiencia_conclusao' => fn () => [...$eq(Audience::isComplete(300, 570, 600), true), ...$eq(Audience::isComplete(299, 600, 600), false), ...$eq(Audience::isComplete(500, 569, 600), false), ...$eq(Audience::isComplete(900, 900, null), false)],
    'tv_audiencia_media' => fn () => [...$eq(Audience::average(1000, 3), 333), ...$eq(Audience::average(0, 0), null)],
    'tv_aparelhos' => fn () => [...$eq(Audience::device('Mozilla/5.0 (SMART-TV; LINUX; Tizen 6.0) AppleWebKit/537.36'), 'tv'), ...$eq(Audience::device('Mozilla/5.0 (Web0S; Linux/SmartTV)'), 'tv'),
        ...$eq(Audience::device('Mozilla/5.0 (Linux; Android 14; SM-A546) AppleWebKit/537.36 Chrome/120 Mobile Safari/537.36'), 'phone'), ...$eq(Audience::device('Mozilla/5.0 (Linux; Android 13; SM-X200) AppleWebKit/537.36 Chrome/120 Safari/537.36'), 'tablet'),
        ...$eq(Audience::device('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120'), 'desktop'), ...$eq(Audience::isBot('Mozilla/5.0 (compatible; Googlebot/2.1)'), true), ...$eq(Audience::isBot('WhatsApp/2.23'), true), ...$eq(Audience::isBot('Mozilla/5.0 (Windows NT 10.0)'), false)],

    'tv_dominios' => fn () => [...$eq(Source::host('https://CDN.Exemplo.com.br/x'), 'cdn.exemplo.com.br'), ...$eq(Source::host('127.0.0.1'), null), ...$eq(Source::host('localhost'), null), ...$eq(Source::host('banco.internal'), null),
        ...$eq(Source::allowed('cdn.exemplo.com', ['exemplo.com']), true), ...$eq(Source::allowed('maexemplo.com', ['exemplo.com']), false)],
    'tv_fontes' => fn () => [...$eq(Source::file('https://cdn.exemplo.com/a/show.mp4?x=1', ['exemplo.com']), ['provider' => 'mp4', 'ref' => 'https://cdn.exemplo.com/a/show.mp4?x=1']), ...$eq(Source::file('https://exemplo.com/live.m3u8', ['exemplo.com'])['provider'], 'hls'),
        ...$eq($error(fn () => Source::file('http://exemplo.com/a.mp4', ['exemplo.com'])), 'invalid_url'), ...$eq($error(fn () => Source::file('https://exemplo.com:8443/a.mp4', ['exemplo.com'])), 'invalid_url'), ...$eq($error(fn () => Source::file('https://x@exemplo.com/a.mp4', ['exemplo.com'])), 'invalid_url'),
        ...$eq($error(fn () => Source::file('https://outro.com/a.mp4', ['exemplo.com'])), 'host_not_allowed'), ...$eq($error(fn () => Source::file('https://exemplo.com/a.exe', ['exemplo.com'])), 'unsupported_source')],
    'tv_lista_hls' => fn () => [...$eq(Source::playlist("#EXTM3U\n#EXTINF:4,\na.ts\n")[0], 'live'), ...$eq(Source::playlist("#EXTM3U\n#EXTINF:4,\na.ts\n#EXT-X-ENDLIST")[0], 'ended'), ...$eq(Source::playlist('<html>404</html>')[0], null), ...$eq(Source::playlist("#EXTM3U\n")[0], null),
        ...$eq(Source::playlist("#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=1\n720/index.m3u8\n"), ['master', '720/index.m3u8'])],
    'tv_variante_hls' => fn () => [...$eq(Source::resolve('https://a.com/live/x.m3u8?t=1', '720/i.m3u8'), 'https://a.com/live/720/i.m3u8'), ...$eq(Source::resolve('https://a.com/live/x.m3u8', '/i.m3u8'), 'https://a.com/i.m3u8'), ...$eq(Source::resolve('https://a.com/x.m3u8', 'https://b.com/i.m3u8'), 'https://b.com/i.m3u8')],
    // 1 h 2 min 3 s = 3723
    'tv_duracao' => fn () => [...$eq(Source::duration('1:02:03'), 3723), ...$eq(Source::duration('45:10'), 2710), ...$eq(Source::duration('90'), 90), ...$eq(Source::duration(''), null), ...$eq($error(fn () => Source::duration('12:75')), 'invalid_duration'), ...$eq($error(fn () => Source::duration('abc')), 'invalid_duration')],
];
