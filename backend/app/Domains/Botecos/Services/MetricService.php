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

    private static function today(): string
    {
        return Carbon::now((string) config('onibus.botecos.timezone', 'America/Sao_Paulo'))->format('Y-m-d');
    }

    /** Conta uma vez por pessoa a cada 30 min (chave temporária com hash; nada fica no banco) e ignora robôs. */
    public function bump(Place $p, string $field, ?string $ip, ?string $agent): void
    {
        if (! in_array($field, self::FIELDS, true) || ! $agent || preg_match('/^whatsapp|bot|crawl|spider|facebookexternalhit/i', $agent)) {
            return;
        }
        $key = 'bt:m:'.hash_hmac('sha256', "{$p->id}|{$field}|{$ip}|{$agent}", (string) config('app.key'));
        if (! Cache::add($key, 1, 1800)) {
            return;
        }
        DB::table('bt_metrics')->upsert([['place_id' => $p->id, 'day' => self::today(), $field => 1]], ['place_id', 'day'], [$field => DB::raw("bt_metrics.{$field} + 1")]);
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
