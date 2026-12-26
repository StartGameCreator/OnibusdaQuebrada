<?php

namespace App\Domains\Mecanica\Services;

use App\Domains\Mecanica\Engine\Reputation;
use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Models\Review;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Support\MeCatalog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Números da oficina: visitas e toques por dia. Só somas, nunca quem visitou. */
class MeMetrics
{
    public const FIELDS = ['views', 'whatsapp', 'calls', 'maps', 'site', 'social', 'shares', 'videos'];

    /** período => dias */
    public const PERIODS = ['week' => 7, 'month' => 30, 'year' => 365];

    /** Uma vez por pessoa a cada 30 min (chave temporária com hash; nada fica no banco), sem robôs. */
    public function bump(Workshop $w, string $field, ?string $ip, ?string $agent, string $detail = ''): void
    {
        if (! in_array($field, self::FIELDS, true) || ! $agent || preg_match('/^whatsapp|bot|crawl|spider|facebookexternalhit/i', $agent)
            || ! Cache::add('me:m:'.MeCatalog::hash('visit', "{$w->id}|{$field}|{$detail}|{$ip}|{$agent}"), 1, 1800)) {
            return;
        }
        DB::table('me_metrics')->upsert([['workshop_id' => $w->id, 'day' => Carbon::now($w->timezone)->format('Y-m-d'), $field => 1]], ['workshop_id', 'day'], [$field => DB::raw("me_metrics.{$field} + 1")]);
    }

    /** Painel da oficina: totais, série (por dia; por mês no ano) e agendamentos do período. */
    public function summary(Workshop $w, string $period): array
    {
        $days = self::PERIODS[$period];
        $from = Carbon::now($w->timezone)->startOfDay()->subDays($days - 1);
        $rows = DB::table('me_metrics')->where('workshop_id', $w->id)->where('day', '>=', $from->format('Y-m-d'))->get();
        $created = Booking::where('workshop_id', $w->id)->where('created_at', '>=', $from->copy()->utc())->get(['created_at', 'status', 'source', 'confirmed_at']);
        $bucket = fn (string $ymd) => $period === 'year' ? substr($ymd, 0, 7) : $ymd;
        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $k = $bucket($from->copy()->addDays($i)->format('Y-m-d'));
            $series[$k] ??= ['day' => $k, 'bookings' => 0] + array_fill_keys(self::FIELDS, 0);
        }
        $totals = array_fill_keys(self::FIELDS, 0);
        foreach ($rows as $r) {
            $k = $bucket(substr((string) $r->day, 0, 10));
            foreach (self::FIELDS as $f) {
                $totals[$f] += (int) $r->{$f};
                isset($series[$k]) && $series[$k][$f] += (int) $r->{$f};
            }
        }
        foreach ($created as $b) {
            $k = $bucket($b->created_at->copy()->tz($w->timezone)->format('Y-m-d'));
            isset($series[$k]) && $series[$k]['bookings']++;
        }
        $site = $created->where('source', 'site')->count();

        return ['period' => $period, 'totals' => $totals, 'series' => array_values($series), 'bookings' => ['received' => $created->count(), 'from_site' => $site, 'confirmed' => $created->whereNotNull('confirmed_at')->count(),
            'done' => Booking::where('workshop_id', $w->id)->where('status', 'done')->where('done_at', '>=', $from->copy()->utc())->count(), 'pending_now' => Booking::where('workshop_id', $w->id)->where('status', 'pending')->count()],
            'reviews' => ['count' => $w->rating_count, 'average' => $w->rating_avg, 'new' => Review::where('workshop_id', $w->id)->where('status', 'visible')->where('created_at', '>=', $from->copy()->utc())->count()],
            'conversion_bp' => Reputation::conversion($site, $totals['views'])];
    }
}
