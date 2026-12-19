<?php

namespace App\Domains\Schedule\Services;

use App\Domains\Schedule\Models\Holiday;
use App\Domains\Schedule\Models\Schedule;
use App\Domains\Schedule\Models\ServiceCalendar;
use Carbon\CarbonImmutable;

/** Consultas de horários programados no fuso local (America/Sao_Paulo), considerando feriados. */
final class ScheduleQuery
{
    public const TZ = 'America/Sao_Paulo';

    /** Feriado nacional ou estadual/distrital (municipal quando o município é informado). */
    public function isHoliday(CarbonImmutable $date, ?int $municipalityId = null): bool
    {
        return Holiday::whereDate('date', $date->toDateString())
            ->where(fn ($q) => $q->whereIn('scope', ['national', 'state'])
                ->when($municipalityId, fn ($w) => $w->orWhere('municipality_id', $municipalityId)))
            ->exists();
    }

    /** IDs dos calendários que operam na data. Em feriado, vale o calendário de feriados (se houver). */
    public function calendarIdsFor(CarbonImmutable $date, ?int $municipalityId = null): array
    {
        $holiday = $this->isHoliday($date, $municipalityId);
        $calendars = ServiceCalendar::all();

        if ($holiday) {
            $ids = $calendars->filter(fn (ServiceCalendar $c) => $c->runsOn($date, true))->pluck('id')->all();
            if ($ids) {
                return $ids;
            }

            // Sem calendário de feriado cadastrado: usa o de domingo, prática comum das operadoras
            return $calendars->filter(fn (ServiceCalendar $c) => (bool) $c->sunday)->pluck('id')->all();
        }

        return $calendars->filter(fn (ServiceCalendar $c) => $c->runsOn($date))->pluck('id')->all();
    }

    /**
     * Próximas partidas programadas de cada sentido, a partir de agora.
     *
     * @param  list<int>  $variantIds
     * @return array<int, list<string>> variant_id => ["HH:MM", ...]
     */
    public function nextDepartures(array $variantIds, int $limit = 3, ?CarbonImmutable $now = null): array
    {
        $now = ($now ?? CarbonImmutable::now())->setTimezone(self::TZ);
        $calendars = $this->calendarIdsFor($now);
        if (! $variantIds || ! $calendars) {
            return [];
        }

        return Schedule::whereIn('line_variant_id', $variantIds)
            ->whereIn('service_calendar_id', $calendars)
            ->where('departure_time', '>=', $now->format('H:i:s'))
            ->orderBy('departure_time')
            ->get(['line_variant_id', 'departure_time'])
            ->groupBy('line_variant_id')
            ->map(fn ($g) => $g->take($limit)->map(fn ($s) => substr((string) $s->departure_time, 0, 5))->values()->all())
            ->all();
    }
}
