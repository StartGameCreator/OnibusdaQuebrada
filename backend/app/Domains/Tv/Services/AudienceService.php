<?php

namespace App\Domains\Tv\Services;

use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tv\Engine\Audience;
use App\Domains\Tv\Models\TvCategory;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Models\TvStream;
use App\Domains\Tv\Support\TvSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Audiência: o servidor abre a reprodução, confere o tempo pelo próprio relógio e soma por dia. Endereço de IP e navegador
 * só entram numa chave temporária com hash, para a mesma pessoa não contar de novo; nada disso vai para o banco.
 */
class AudienceService
{
    private const TOKEN_TTL = 21600;           // 6 h de reprodução

    private const REPLAY = 1800;               // recarregar a página em 30 min não abre outra reprodução

    private const REVIEW = 21600;              // a mesma pessoa vale uma visualização por vídeo a cada 6 h

    private static function visitor(?string $ip, string $agent): string
    {
        return hash_hmac('sha256', "tv|{$ip}|{$agent}", (string) config('app.key'));
    }

    /** @return string token da reprodução */
    public function open(?TvEpisode $e, ?TvStream $s, ?string $ip, string $agent): string
    {
        $who = self::visitor($ip, $agent);
        $what = $e ? "e{$e->id}" : "s{$s->id}";
        $bot = Audience::isBot($agent);
        $st = ['program' => $e?->program_id ?? 0, 'episode' => $e?->id ?? 0, 'stream' => $s?->id ?? 0, 'duration' => $e?->media?->duration_seconds, 'device' => Audience::device($agent), 'key' => "{$what}:{$who}", 'seconds' => 0, 'last' => now()->timestamp, 'viewed' => false, 'done' => false, 'bot' => $bot];
        $token = Str::random(40);
        Cache::put("tv:play:{$token}", $st, self::TOKEN_TTL);
        if (! $bot && Cache::add("tv:start:{$st['key']}", 1, self::REPLAY)) {
            $this->add($st, ['plays' => 1]);
        }

        return $token;
    }

    /** Aviso do player a cada poucos segundos, com quanto rodou desde o último e o ponto atual. */
    public function beat(string $token, int $watched, int $position, ?int $duration): void
    {
        Cache::lock("tv:beat:{$token}", 5)->get(function () use ($token, $watched, $position, $duration) {
            $st = Cache::get("tv:play:{$token}");
            if (! $st) {
                throw new TrackingException('play_expired', 'Reprodução encerrada.', 410);
            }
            $now = now()->timestamp;
            $ok = Audience::credit($watched, $now - $st['last']);
            // Vídeo cadastrado sem duração usa a que o player informou
            $st['duration'] ??= $st['episode'] && $duration ? min(86400, $duration) : null;
            $st['seconds'] += $ok;
            $st['last'] = $now;
            $inc = $ok ? ['seconds' => $ok] : [];
            if (! $st['viewed'] && Audience::isView($st['seconds'], $st['duration'])) {
                $st['viewed'] = true;
                if (! $st['bot'] && Cache::add("tv:view:{$st['key']}", 1, self::REVIEW)) {
                    $inc['views'] = 1;
                }
            }
            if (! $st['done'] && Audience::isComplete($st['seconds'], $position, $st['duration'])) {
                $st['done'] = true;
                if (! $st['bot'] && Cache::add("tv:done:{$st['key']}", 1, self::REVIEW)) {
                    $inc['completes'] = 1;
                }
            }
            Cache::put("tv:play:{$token}", $st, self::TOKEN_TTL);
            if ($inc && ! $st['bot']) {
                $this->add($st, $inc);
            }
        });
    }

    private function add(array $st, array $inc): void
    {
        DB::table('tv_metrics')->upsert([['day' => TvSettings::today(), 'program_id' => $st['program'], 'episode_id' => $st['episode'], 'stream_id' => $st['stream'], 'device' => $st['device']] + $inc],
            ['day', 'program_id', 'episode_id', 'stream_id', 'device'], collect($inc)->map(fn ($v, $k) => DB::raw("tv_metrics.{$k} + ".(int) $v))->all());
    }

    /** Visita ao site (0) ou a um canal, uma por pessoa a cada 30 min. */
    public function visit(int $categoryId, ?string $ip, string $agent): void
    {
        if (Audience::isBot($agent) || ! Cache::add("tv:visit:{$categoryId}:".self::visitor($ip, $agent), 1, self::REPLAY)) {
            return;
        }
        DB::table('tv_visits')->upsert([['day' => TvSettings::today(), 'category_id' => $categoryId, 'device' => Audience::device($agent), 'visits' => 1]], ['day', 'category_id', 'device'], ['visits' => DB::raw('tv_visits.visits + 1')]);
    }

    /** @return array<int, int> program_id => visualizações dos últimos dias, do maior para o menor */
    public static function popular(int $days = 30, int $limit = 60): array
    {
        return DB::table('tv_metrics')->where('day', '>=', Carbon::parse(TvSettings::today())->subDays($days - 1)->format('Y-m-d'))->where('program_id', '>', 0)
            ->selectRaw('program_id, sum(views) as n')->groupBy('program_id')->havingRaw('sum(views) > 0')->orderByRaw('sum(views) desc, program_id desc')->limit($limit)->pluck('n', 'program_id')->map(fn ($n) => (int) $n)->all();
    }

    /** Relatório do período para o painel. */
    public function report(int $days): array
    {
        $first = Carbon::parse(TvSettings::today())->subDays($days - 1);
        $from = $first->format('Y-m-d');
        $sum = 'coalesce(sum(plays),0) as plays, coalesce(sum(views),0) as views, coalesce(sum(completes),0) as completes, coalesce(sum(seconds),0) as seconds';
        $row = fn ($r) => ['plays' => (int) $r->plays, 'views' => (int) $r->views, 'completes' => (int) $r->completes, 'seconds' => (int) $r->seconds, 'average_seconds' => Audience::average((int) $r->seconds, (int) $r->plays)];
        $m = fn () => DB::table('tv_metrics')->where('day', '>=', $from);
        $v = fn () => DB::table('tv_visits')->where('day', '>=', $from);

        $byDay = $m()->selectRaw("day, {$sum}")->groupBy('day')->get()->keyBy(fn ($r) => substr((string) $r->day, 0, 10));
        $visits = $v()->where('category_id', 0)->selectRaw('day, sum(visits) as n')->groupBy('day')->get()->mapWithKeys(fn ($r) => [substr((string) $r->day, 0, 10) => (int) $r->n]);
        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $first->copy()->addDays($i)->format('Y-m-d');
            $series[] = ['day' => $d, 'views' => (int) ($byDay[$d]->views ?? 0), 'plays' => (int) ($byDay[$d]->plays ?? 0), 'visits' => (int) ($visits[$d] ?? 0)];
        }

        $programs = $m()->where('program_id', '>', 0)->selectRaw("program_id, {$sum}")->groupBy('program_id')->orderByRaw('sum(views) desc, sum(plays) desc')->get();
        $names = TvProgram::withTrashed()->whereIn('id', $programs->pluck('program_id'))->get(['id', 'title', 'slug', 'category_id'])->keyBy('id');
        $channels = TvCategory::whereNull('parent_id')->pluck('name', 'id');
        $opened = $v()->where('category_id', '>', 0)->selectRaw('category_id, sum(visits) as n')->groupBy('category_id')->pluck('n', 'category_id');
        $cats = $channels->map(fn ($name, $id) => ['name' => $name, 'visits' => (int) ($opened[$id] ?? 0), 'views' => (int) $programs->filter(fn ($p) => ($names[$p->program_id]->category_id ?? null) === $id)->sum('views')])
            ->sortByDesc(fn ($c) => [$c['views'], $c['visits']])->values();
        $streams = $m()->where('stream_id', '>', 0)->selectRaw("stream_id, {$sum}")->groupBy('stream_id')->orderByRaw('sum(views) desc')->limit(10)->get();
        $titles = TvStream::whereIn('id', $streams->pluck('stream_id'))->pluck('title', 'id');

        return ['days' => $days, 'totals' => $row($m()->selectRaw($sum)->first()) + ['visits' => array_sum(array_column($series, 'visits'))], 'series' => $series,
            'programs' => $programs->take(50)->map(fn ($p) => ['title' => $names[$p->program_id]->title ?? 'Programa excluído', 'slug' => $names[$p->program_id]->slug ?? null, 'channel' => $channels[$names[$p->program_id]->category_id ?? 0] ?? null] + $row($p))->values(),
            'categories' => $cats, 'streams' => $streams->map(fn ($s) => ['title' => $titles[$s->stream_id] ?? 'Transmissão excluída'] + $row($s))->values(),
            'devices' => $m()->selectRaw("device, {$sum}")->groupBy('device')->get()->map(fn ($r) => ['device' => $r->device] + $row($r))->sortByDesc('plays')->values()];
    }
}
