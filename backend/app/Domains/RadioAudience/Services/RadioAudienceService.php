<?php

namespace App\Domains\RadioAudience\Services;

use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Support\Geo;
use App\Domains\Radio\Models\RadioProgram;
use App\Domains\Radio\Services\RadioNowPlayingService;
use App\Domains\RadioAudience\Models\RadioListenSession;
use App\Domains\Schedule\Services\ScheduleQuery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Audiência da rádio por origem (app do ônibus, site da rádio, portal de notícias) e, com
 * consentimento do ouvinte, por região aproximada. Regras de privacidade:
 * - nada de usuário, IP, user agent completo ou identificador persistente do aparelho;
 * - coordenadas chegam arredondadas pelo aparelho, viram uma célula geohash e são descartadas;
 * - células com poucas sessões não aparecem no relatório (k-anonimato simples);
 * - sessões brutas são apagadas após raw_retention_days; ficam só os agregados.
 */
class RadioAudienceService
{
    public const TZ = ScheduleQuery::TZ;

    public const SOURCES = ['onibus_app', 'radio_site', 'news_site'];

    public const PLATFORMS = ['web', 'pwa', 'android', 'ios'];

    public const DEVICES = ['mobile', 'tablet', 'desktop'];

    public const VIAS = ['direct', 'onibus', 'radio', 'noticias', 'lojas', 'google', 'facebook', 'instagram', 'whatsapp', 'youtube', 'tiktok', 'x', 'other'];

    public function __construct(private readonly RadioNowPlayingService $np) {}

    /** Início de uma audição. Idempotente pelo id gerado no aparelho. */
    public function start(array $d, bool $loggedIn): RadioListenSession
    {
        $existing = RadioListenSession::find($d['session_id']);
        if ($existing) {
            return $existing;
        }
        $now = now();
        $air = $this->onAir();
        $geo = isset($d['lat'], $d['lng']) ? $this->locate((float) $d['lat'], (float) $d['lng']) : null;

        return RadioListenSession::create([
            'id' => $d['session_id'],
            'source' => $d['source'],
            'platform' => $d['platform'],
            'device' => $d['device'],
            'via' => $this->via($d['via'] ?? null, $d['source']),
            'campaign' => isset($d['campaign']) ? mb_substr(preg_replace('/[^\w\-. ]/u', '', (string) $d['campaign']), 0, 60) ?: null : null,
            'logged_in' => $loggedIn,
            'geo_consent' => $geo !== null,
            'geo_cell' => $geo['cell'] ?? null,
            'municipality_id' => $geo['municipality_id'] ?? null,
            'administrative_region_id' => $geo['region_id'] ?? null,
            'radio_program_id' => $air['program_id'],
            'was_live' => $air['is_live'],
            'started_at' => $now,
            'last_seen_at' => $now,
            'listened_seconds' => 0,
        ]);
    }

    /**
     * "Ainda ouvindo". O tempo ouvido é calculado aqui (não confia no aparelho) e limitado ao
     * intervalo esperado, para um aparelho dormindo não inflar a audiência.
     */
    public function beat(RadioListenSession $s, ?float $lat = null, ?float $lng = null): void
    {
        if ($s->ended_at) {
            return;
        }
        $elapsed = max(0, (int) $s->last_seen_at->diffInSeconds(now()));
        $s->listened_seconds += min($elapsed, (int) (config('onibus.radio_audience.beat_seconds') * 1.5));
        $s->last_seen_at = now();
        if ($lat !== null && $lng !== null && ! $s->geo_cell) {
            $geo = $this->locate($lat, $lng);
            $s->fill(['geo_consent' => true, 'geo_cell' => $geo['cell'], 'municipality_id' => $geo['municipality_id'], 'administrative_region_id' => $geo['region_id']]);
        }
        $s->save();
    }

    public function end(RadioListenSession $s): void
    {
        if ($s->ended_at) {
            return;
        }
        $this->beat($s);
        $s->forceFill(['ended_at' => now()])->save();
    }

    /** Ouvintes agora (sessões abertas com sinal recente), por origem. */
    public function live(): array
    {
        $rows = RadioListenSession::whereNull('ended_at')
            ->where('last_seen_at', '>=', now()->subSeconds(config('onibus.radio_audience.live_window_seconds')))
            ->selectRaw('source, count(*) as n')->groupBy('source')->pluck('n', 'source');
        $by = collect(self::SOURCES)->mapWithKeys(fn ($s) => [$s => (int) ($rows[$s] ?? 0)])->all();

        return ['total' => array_sum($by), 'by_source' => $by];
    }

    /** Célula geohash + município / região administrativa mais próximos (centros cadastrados). */
    public function locate(float $lat, float $lng): array
    {
        $lat = round($lat, 2);
        $lng = round($lng, 2);
        $places = Cache::remember('radio:audience:places', 3600, fn () => [
            'm' => Municipality::where('is_active', true)->whereNotNull('center_lat')->get(['id', 'center_lat', 'center_lng', 'is_federal_district'])->toArray(),
            'r' => AdministrativeRegion::where('is_active', true)->whereNotNull('center_lat')->get(['id', 'municipality_id', 'center_lat', 'center_lng'])->toArray(),
        ]);
        $nearest = function (array $items, float $maxKm) use ($lat, $lng) {
            $best = null;
            $bestD = $maxKm * 1000;
            foreach ($items as $i) {
                $d = Geo::distanceMeters($lat, $lng, (float) $i['center_lat'], (float) $i['center_lng']);
                if ($d < $bestD) {
                    $bestD = $d;
                    $best = $i;
                }
            }

            return $best;
        };
        $m = $nearest($places['m'], (float) config('onibus.radio_audience.max_municipality_km'));
        $r = $m ? $nearest(array_values(array_filter($places['r'], fn ($x) => $x['municipality_id'] === $m['id'])), 25) : null;

        return [
            'cell' => Geo::geohash($lat, $lng, (int) config('onibus.radio_audience.geohash_precision')),
            'municipality_id' => $m['id'] ?? null,
            'region_id' => $r['id'] ?? null,
        ];
    }

    /** Agrega uma hora fechada (idempotente: refaz os números daquela hora). */
    public function rollupHour(CarbonImmutable $hour): void
    {
        $from = $hour->utc()->startOfHour();
        $to = $from->addHour();
        $sessions = RadioListenSession::where('started_at', '>=', $from)->where('started_at', '<', $to);

        DB::transaction(function () use ($sessions, $from, $to) {
            DB::table('radio_audience_hourly')->where('hour', $from)->delete();
            $rows = (clone $sessions)->selectRaw('source, platform, via, logged_in, count(*) as sessions, coalesce(sum(listened_seconds),0) as secs, sum(case when geo_consent then 1 else 0 end) as geo')
                ->groupBy('source', 'platform', 'via', 'logged_in')->get();
            foreach ($rows as $r) {
                DB::table('radio_audience_hourly')->insert([
                    'hour' => $from, 'source' => $r->source, 'platform' => $r->platform, 'via' => $r->via, 'logged_in' => (bool) $r->logged_in,
                    'sessions' => $r->sessions, 'listened_seconds' => $r->secs, 'geo_sessions' => $r->geo,
                ]);
            }

            // Pico de simultâneos: amostra a cada 5 minutos dentro da hora
            DB::table('radio_audience_peaks')->where('hour', $from)->delete();
            $peaks = array_fill_keys([...self::SOURCES, 'all'], 0);
            for ($t = $from; $t < $to; $t = $t->addMinutes(5)) {
                $counts = RadioListenSession::where('started_at', '<=', $t)->where('last_seen_at', '>=', $t->subSeconds((int) config('onibus.radio_audience.beat_seconds')))
                    ->selectRaw('source, count(*) as n')->groupBy('source')->pluck('n', 'source');
                foreach ($counts as $src => $n) {
                    $peaks[$src] = max($peaks[$src] ?? 0, (int) $n);
                }
                $peaks['all'] = max($peaks['all'], (int) $counts->sum());
            }
            foreach ($peaks as $src => $peak) {
                if ($peak > 0) {
                    DB::table('radio_audience_peaks')->insert(['hour' => $from, 'source' => $src, 'peak' => $peak]);
                }
            }
        });
    }

    /** Agrega geografia e programas de um dia local (Y-m-d, fuso de Brasília; idempotente). */
    public function rollupDay(string $day): void
    {
        $local = CarbonImmutable::parse($day, self::TZ)->startOfDay();
        $from = $local->utc();
        $to = $local->addDay()->utc();
        $base = RadioListenSession::where('started_at', '>=', $from)->where('started_at', '<', $to);

        DB::transaction(function () use ($base, $local) {
            $d = $local->toDateString();
            DB::table('radio_audience_geo_daily')->where('day', $d)->delete();
            $geo = (clone $base)->where('geo_consent', true)
                ->selectRaw('source, coalesce(municipality_id,0) as m, coalesce(administrative_region_id,0) as r, coalesce(geo_cell,\'\') as c, count(*) as n, coalesce(sum(listened_seconds),0) as secs')
                ->groupBy('source', 'm', 'r', 'c')->get();
            foreach ($geo as $g) {
                DB::table('radio_audience_geo_daily')->insert(['day' => $d, 'source' => $g->source, 'municipality_key' => $g->m, 'region_key' => $g->r, 'geo_cell' => $g->c, 'sessions' => $g->n, 'listened_seconds' => $g->secs]);
            }
            DB::table('radio_audience_programs')->where('day', $d)->delete();
            $prog = (clone $base)->selectRaw('coalesce(radio_program_id,0) as p, source, count(*) as n, coalesce(sum(listened_seconds),0) as secs')->groupBy('p', 'source')->get();
            foreach ($prog as $p) {
                DB::table('radio_audience_programs')->insert(['day' => $d, 'program_key' => $p->p, 'source' => $p->source, 'sessions' => $p->n, 'listened_seconds' => $p->secs]);
            }
        });
    }

    /** Fecha sessões sem sinal e apaga as brutas antigas (os agregados ficam). */
    public function housekeeping(): void
    {
        RadioListenSession::whereNull('ended_at')
            ->where('last_seen_at', '<', now()->subSeconds(config('onibus.radio_audience.live_window_seconds') * 2))
            ->update(['ended_at' => DB::raw('last_seen_at')]);
        RadioListenSession::where('started_at', '<', now()->subDays(config('onibus.radio_audience.raw_retention_days')))->limit(50_000)->delete();
    }

    /**
     * Relatório do período (datas locais, inclusive). Atualiza antes a hora e o dia correntes
     * para os números de hoje não ficarem para trás.
     */
    public function report(string $fromDay, string $toDay, ?string $source = null): array
    {
        $fromL = CarbonImmutable::parse($fromDay, self::TZ)->startOfDay();
        $toL = CarbonImmutable::parse($toDay, self::TZ)->endOfDay();
        if ($toL->isFuture() || $toL->isToday()) {
            Cache::remember('radio:audience:refresh', 60, function () {
                $this->rollupHour(CarbonImmutable::now());
                $this->rollupHour(CarbonImmutable::now()->subHour());
                $this->rollupDay(CarbonImmutable::now(self::TZ)->toDateString());

                return true;
            });
        }
        $from = $fromL->utc();
        $to = $toL->utc();
        $src = fn ($q) => $source ? $q->where('source', $source) : $q;

        $hourly = $src(DB::table('radio_audience_hourly')->whereBetween('hour', [$from, $to]));
        $sum = fn ($group) => (clone $hourly)->selectRaw("$group as k, sum(sessions) as sessions, sum(listened_seconds) as secs")->groupBy($group)
            ->orderByDesc('sessions')->get()->map(fn ($r) => ['key' => (string) $r->k, 'sessions' => (int) $r->sessions, 'hours' => round($r->secs / 3600, 1)])->values();

        $tot = (clone $hourly)->selectRaw('coalesce(sum(sessions),0) as s, coalesce(sum(listened_seconds),0) as secs, coalesce(sum(geo_sessions),0) as g, coalesce(sum(case when logged_in then sessions else 0 end),0) as li')->first();
        $sessions = (int) $tot->s;

        // Linha do tempo: por hora em períodos curtos, por dia nos longos
        $peaks = DB::table('radio_audience_peaks')->whereBetween('hour', [$from, $to])->where('source', $source ?? 'all');
        $byHour = $fromL->diffInDays($toL) <= 2;
        $sess = (clone $hourly)->selectRaw('hour, sum(sessions) as s')->groupBy('hour')->pluck('s', 'hour');
        $pk = (clone $peaks)->pluck('peak', 'hour');
        $timeline = [];
        foreach ($sess->keys()->merge($pk->keys())->unique()->sort() as $h) {
            $t = CarbonImmutable::parse($h, 'UTC');
            $key = $byHour ? $t->toIso8601ZuluString() : $t->setTimezone(self::TZ)->toDateString();
            $timeline[$key] ??= ['t' => $key, 'sessions' => 0, 'peak' => 0];
            $timeline[$key]['sessions'] += (int) ($sess[$h] ?? 0);
            $timeline[$key]['peak'] = max($timeline[$key]['peak'], (int) ($pk[$h] ?? 0));
        }

        // Geografia (só quem consentiu) e programas
        $geo = $src(DB::table('radio_audience_geo_daily')->whereBetween('day', [$fromL->toDateString(), $toL->toDateString()]));
        $names = fn (string $table, $ids) => DB::table($table)->whereIn('id', $ids)->pluck('name', 'id');
        $muni = (clone $geo)->selectRaw('municipality_key as k, sum(sessions) as s, sum(listened_seconds) as secs')->groupBy('municipality_key')->orderByDesc('s')->get();
        $mNames = $names('municipalities', $muni->pluck('k'));
        $reg = (clone $geo)->where('region_key', '>', 0)->selectRaw('region_key as k, sum(sessions) as s')->groupBy('region_key')->orderByDesc('s')->limit(40)->get();
        $rNames = $names('administrative_regions', $reg->pluck('k'));
        $k = (int) config('onibus.radio_audience.min_cell_sessions');
        $cells = (clone $geo)->where('geo_cell', '!=', '')->selectRaw('geo_cell as c, sum(sessions) as s')->groupBy('geo_cell')->havingRaw('sum(sessions) >= ?', [$k])->orderByDesc('s')->limit(2000)->get()
            ->map(function ($c) {
                [$lat, $lng] = Geo::geohashCenter($c->c);

                return ['lat' => round($lat, 4), 'lng' => round($lng, 4), 'sessions' => (int) $c->s];
            })->values();
        $prog = $src(DB::table('radio_audience_programs')->whereBetween('day', [$fromL->toDateString(), $toL->toDateString()]))
            ->selectRaw('program_key as k, sum(sessions) as s, sum(listened_seconds) as secs')->groupBy('program_key')->orderByDesc('s')->get();
        $pNames = RadioProgram::whereIn('id', $prog->pluck('k'))->pluck('name', 'id');

        return [
            'period' => ['from' => $fromL->toDateString(), 'to' => $toL->toDateString(), 'source' => $source, 'granularity' => $byHour ? 'hour' : 'day'],
            'live' => $this->live(),
            'totals' => [
                'sessions' => $sessions,
                'hours' => round($tot->secs / 3600, 1),
                'avg_minutes' => $sessions ? round($tot->secs / $sessions / 60, 1) : 0,
                'logged_in_share' => $sessions ? round($tot->li / $sessions, 3) : 0,
                'geo_share' => $sessions ? round($tot->g / $sessions, 3) : 0,
                'peak' => (int) (clone $peaks)->max('peak'),
            ],
            'by_source' => $sum('source'),
            'by_platform' => $sum('platform'),
            'by_via' => $sum('via'),
            'by_account' => (clone $hourly)->selectRaw('source, logged_in, sum(sessions) as s')->groupBy('source', 'logged_in')->get()
                ->map(fn ($r) => ['source' => $r->source, 'logged_in' => (bool) $r->logged_in, 'sessions' => (int) $r->s])->values(),
            'timeline' => array_values($timeline),
            'municipalities' => $muni->map(fn ($r) => ['id' => (int) $r->k ?: null, 'name' => $r->k ? ($mNames[$r->k] ?? '—') : 'Fora do DF e Entorno', 'sessions' => (int) $r->s, 'hours' => round($r->secs / 3600, 1)])->values(),
            'regions' => $reg->map(fn ($r) => ['id' => (int) $r->k, 'name' => $rNames[$r->k] ?? '—', 'sessions' => (int) $r->s])->values(),
            'cells' => $cells,
            'min_cell_sessions' => $k,
            'programs' => $prog->map(fn ($r) => ['id' => (int) $r->k ?: null, 'name' => $r->k ? ($pNames[$r->k] ?? 'Programa removido') : 'Programação musical', 'sessions' => (int) $r->s, 'hours' => round($r->secs / 3600, 1)])->values(),
        ];
    }

    /** Programa no ar e se há locutor ao vivo (cache curto para não consultar o AzuraCast a cada play). */
    private function onAir(): array
    {
        return Cache::remember('radio:audience:onair', 60, function () {
            try {
                $station = $this->np->station();
                $now = $station ? $this->np->now($station) : null;
            } catch (Throwable) {
                $now = null;
            }

            return ['program_id' => $now['current_program']['id'] ?? null, 'is_live' => (bool) ($now['live']['is_live'] ?? false)];
        });
    }

    /** Normaliza "de onde veio" para uma lista fechada (sem guardar URL de referência). */
    private function via(?string $via, string $source): string
    {
        $via = strtolower(trim((string) $via));
        if ($via === '' || $via === 'direct') {
            return 'direct';
        }
        // O próprio site não conta como origem
        $self = ['onibus_app' => 'onibus', 'radio_site' => 'radio', 'news_site' => 'noticias'][$source];

        return in_array($via, self::VIAS, true) ? ($via === $self ? 'direct' : $via) : 'other';
    }
}
