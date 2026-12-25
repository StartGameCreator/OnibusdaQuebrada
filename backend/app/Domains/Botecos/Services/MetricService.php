<?php

namespace App\Domains\Botecos\Services;

use App\Domains\Botecos\Models\Place;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Números da página (visitas e cliques por dia). Só somas: não guarda quem visitou. */
class MetricService
{
    public const FIELDS = ['views', 'whatsapp', 'maps', 'social'];

    public static function today(): string
    {
        return Carbon::now((string) config('onibus.botecos.timezone', 'America/Sao_Paulo'))->format('Y-m-d');
    }

    /** Uma vez por pessoa a cada 30 min (chave temporária com hash; nada fica no banco), sem robôs. */
    private static function counts(string $what, ?string $ip, ?string $agent): bool
    {
        return $agent && ! preg_match('/^whatsapp|bot|crawl|spider|facebookexternalhit/i', $agent)
            && Cache::add('bt:m:'.hash_hmac('sha256', "{$what}|{$ip}|{$agent}", (string) config('app.key')), 1, 1800);
    }

    public function bump(Place $p, string $field, ?string $ip, ?string $agent): void
    {
        if (! in_array($field, self::FIELDS, true) || ! self::counts("{$p->id}|{$field}", $ip, $agent)) {
            return;
        }
        DB::table('bt_metrics')->upsert([['place_id' => $p->id, 'day' => self::today(), $field => 1]], ['place_id', 'day'], [$field => DB::raw("bt_metrics.{$field} + 1")]);
    }

    /** Visita a uma página do portal (início, busca, mapa, concurso ou cidade), com a mesma regra de uma vez por pessoa a cada 30 min. */
    public function page(string $page, ?string $ip, ?string $agent): void
    {
        if (self::counts("p:{$page}", $ip, $agent)) {
            DB::table('bt_page_views')->upsert([['page' => $page, 'day' => self::today(), 'views' => 1]], ['page', 'day'], ['views' => DB::raw('bt_page_views.views + 1')]);
        }
    }

    /** Totais e série por dia do período. */
    public function summary(int $placeId, int $days = 30): array
    {
        $from = Carbon::parse(self::today())->subDays($days - 1);
        $rows = DB::table('bt_metrics')->where('place_id', $placeId)->where('day', '>=', $from->format('Y-m-d'))->get()->keyBy(fn ($r) => substr((string) $r->day, 0, 10));
        $series = [];
        $totals = array_fill_keys(self::FIELDS, 0);
        for ($i = 0; $i < $days; $i++) {
            $day = $from->copy()->addDays($i)->format('Y-m-d');
            $point = ['day' => $day];
            foreach (self::FIELDS as $f) {
                $point[$f] = (int) ($rows[$day]->{$f} ?? 0);
                $totals[$f] += $point[$f];
            }
            $series[] = $point;
        }

        return ['days' => $days, 'totals' => $totals, 'series' => $series];
    }
}
