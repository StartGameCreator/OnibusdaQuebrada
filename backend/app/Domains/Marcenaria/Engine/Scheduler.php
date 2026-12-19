<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Programação da produção (ADR-077, seção 20): sequência por capacidade finita, para frente. PHP puro.
 *
 * Tempo em "minutos absolutos" contados a partir da 00:00 do dia 0. Cada máquina/estação trabalha uma janela por dia útil
 * ([início do expediente, início + capacidade diária)) e faz uma operação por vez; operação sem máquina usa a jornada padrão
 * e pode correr em paralelo. Operação maior que a janela continua no próximo dia útil. Dependências são respeitadas;
 * entre as prontas, vai primeiro a de maior prioridade (1 = urgente), depois a de prazo mais cedo, depois a ordem informada.
 */
final class Scheduler
{
    /** @param array{weekday0: int, workdays: list<int>, day_start: int, day_minutes: int} $cal weekday0 = dia ISO (1 seg … 7 dom) do dia 0 */
    public function __construct(private readonly array $cal)
    {
        if (! array_intersect($cal['workdays'], [1, 2, 3, 4, 5, 6, 7])) {
            throw new EngineError('no_workdays', 'Informe ao menos um dia útil.');
        }
        if ($cal['day_start'] < 0 || $cal['day_start'] >= 1440) {
            throw new EngineError('bad_day_start', 'Início do expediente inválido.');
        }
    }

    public function isWorkday(int $day): bool
    {
        return in_array((($this->cal['weekday0'] - 1 + $day) % 7 + 7) % 7 + 1, $this->cal['workdays'], true);
    }

    private function cap(int $cap): int
    {
        if ($cap <= 0) {
            throw new EngineError('bad_capacity', 'Capacidade diária precisa ser maior que zero.');
        }

        return min($cap, 1440 - $this->cal['day_start']);
    }

    /** Primeiro instante de trabalho a partir de $t numa janela diária de $cap minutos. */
    private function normalize(int $t, int $cap): int
    {
        $d = intdiv($t, 1440);
        for ($guard = 0; $guard < 3700; $guard++, $d++) {
            if ($this->isWorkday($d)) {
                $ws = $d * 1440 + $this->cal['day_start'];
                $t = max($t, $ws);
                if ($t < $ws + $cap) {
                    return $t;
                }
            }
        }
        throw new EngineError('horizon', 'Programação passou de 10 anos.');
    }

    /** @return array{0: int, 1: int} início e fim ao consumir $minutes a partir de $t */
    public function place(int $t, int $minutes, int $cap): array
    {
        $cap = $this->cap($cap);
        $t = $this->normalize($t, $cap);
        $start = $t;
        $left = max(0, $minutes);
        while ($left > 0) {
            $we = intdiv($t, 1440) * 1440 + $this->cal['day_start'] + $cap;
            $avail = $we - $t;
            if ($left <= $avail) {
                $t += $left;
                break;
            }
            $left -= $avail;
            $t = $this->normalize((intdiv($t, 1440) + 1) * 1440, $cap); // janela cheia: continua no próximo dia útil
        }

        return [$start, $t];
    }

    /**
     * @param  array<int, array{minutes: int, center: ?int, deps: list<int>, prio: int, due: ?int, earliest: int, seq: int}>  $ops  (id => dados)
     * @param  array<int, int>  $centers  capacidade diária (min) por máquina/estação
     * @return array{plan: array<int, array{start: int, end: int, late: bool}>, unscheduled: list<int>}
     */
    public function plan(array $ops, array $centers): array
    {
        $free = [];
        $out = [];
        $left = $ops;
        while ($left) {
            $ready = array_filter($left, fn ($o) => ! array_diff(array_intersect($o['deps'], array_keys($ops)), array_keys($out)));
            if (! $ready) {
                break; // dependência circular: o que sobrou fica sem programação
            }
            uasort($ready, fn ($a, $b) => [$a['prio'], $a['due'] ?? PHP_INT_MAX, $a['seq']] <=> [$b['prio'], $b['due'] ?? PHP_INT_MAX, $b['seq']]);
            $id = array_key_first($ready);
            $o = $ready[$id];
            $est = $o['earliest'];
            foreach ($o['deps'] as $d) {
                if (isset($out[$d])) {
                    $est = max($est, $out[$d]['end']);
                }
            }
            $c = $o['center'];
            $cap = $c !== null && isset($centers[$c]) ? $centers[$c] : $this->cal['day_minutes'];
            if ($c !== null) {
                $est = max($est, $free[$c] ?? 0);
            }
            [$s, $e] = $this->place($est, $o['minutes'], $cap);
            if ($c !== null) {
                $free[$c] = $e;
            }
            $out[$id] = ['start' => $s, 'end' => $e, 'late' => $o['due'] !== null && $e > $o['due']];
            unset($left[$id]);
        }

        return ['plan' => $out, 'unscheduled' => array_keys($left)];
    }

    /**
     * Carga por dia: minutos de cada intervalo que caem na janela de trabalho de cada chave (máquina ou pessoa).
     *
     * @param  list<array{key: int|string, start: int, end: int}>  $intervals
     * @param  array<int|string, int>  $caps  capacidade diária por chave (sem chave = jornada padrão)
     * @return array<int|string, array<int, int>> chave => dia => minutos
     */
    public function load(array $intervals, array $caps = []): array
    {
        $out = [];
        foreach ($intervals as $iv) {
            $cap = $this->cap($caps[$iv['key']] ?? $this->cal['day_minutes']);
            for ($d = intdiv($iv['start'], 1440); $d <= intdiv(max($iv['start'], $iv['end'] - 1), 1440); $d++) {
                if (! $this->isWorkday($d)) {
                    continue;
                }
                $ws = $d * 1440 + $this->cal['day_start'];
                $m = max(0, min($iv['end'], $ws + $cap) - max($iv['start'], $ws));
                if ($m > 0) {
                    $out[$iv['key']][$d] = ($out[$iv['key']][$d] ?? 0) + $m;
                }
            }
        }

        return $out;
    }
}
