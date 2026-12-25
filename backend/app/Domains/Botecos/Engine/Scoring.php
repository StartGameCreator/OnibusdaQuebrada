<?php

namespace App\Domains\Botecos\Engine;

/**
 * Notas e classificação do concurso (PHP puro, só inteiros).
 *
 * - 4 critérios com 4 itens cada; item de 0 a 10 em passos de 0,5, guardado em décimos (0 a 100).
 * - Nota do critério = média dos 4 itens. Média da ficha = média dos critérios com os pesos da edição.
 * - Média oficial do participante = média das fichas válidas, com DUAS casas (centésimos, metade para cima). É essa
 *   média que classifica: empate na segunda casa vai para os desempates, na ordem configurada na edição.
 */
final class Scoring
{
    public const CRITERIA = [
        'estabelecimento' => ['Estabelecimento', ['conservacao' => 'Conservação', 'ambiente' => 'Ambiente', 'conforto' => 'Conforto', 'identidade' => 'Identidade do estabelecimento']],
        'organizacao' => ['Organização', ['limpeza' => 'Limpeza', 'organizacao_geral' => 'Organização geral', 'apresentacao_espaco' => 'Apresentação do espaço', 'boas_praticas' => 'Boas práticas observáveis']],
        'atendimento' => ['Atendimento', ['cordialidade' => 'Cordialidade', 'agilidade' => 'Agilidade', 'atencao' => 'Atenção ao cliente', 'experiencia' => 'Qualidade da experiência']],
        'cardapio' => ['Cardápio', ['variedade' => 'Variedade', 'apresentacao_pratos' => 'Apresentação dos pratos', 'criatividade' => 'Criatividade', 'qualidade' => 'Qualidade gastronômica']],
    ];

    public const TIEBREAKERS = [
        'cardapio' => 'Maior nota em Cardápio', 'atendimento' => 'Maior nota em Atendimento', 'organizacao' => 'Maior nota em Organização',
        'estabelecimento' => 'Maior nota em Estabelecimento', 'visitas' => 'Mais visitas de jurados', 'inscricao' => 'Inscrição mais antiga',
    ];

    public const DEFAULT_TIEBREAKERS = ['cardapio', 'atendimento', 'organizacao', 'estabelecimento'];

    /** Confere a ficha: todos os itens, 0 a 10, de meio em meio ponto. Devolve décimos na ordem do catálogo. */
    public static function normalize(array $input): array
    {
        $out = [];
        foreach (self::CRITERIA as [$label, $items]) {
            foreach ($items as $k => $name) {
                $v = $input[$k] ?? null;
                if ($v === null || $v === '' || ! is_numeric($v)) {
                    throw new BtError('missing_score', "Falta a nota de {$name} ({$label}).");
                }
                $tenths = (int) round((float) $v * 10);
                if ($tenths < 0 || $tenths > 100 || abs((float) $v * 10 - $tenths) > 1e-6 || $tenths % 5 !== 0) {
                    throw new BtError('invalid_score', "A nota de {$name} precisa ser de 0 a 10, de meio em meio ponto.");
                }
                $out[$k] = $tenths;
            }
        }

        return $out;
    }

    /** Pesos inteiros de 1 a 10 por critério; ausente = 1. */
    public static function weights(?array $w): array
    {
        $out = [];
        foreach (array_keys(self::CRITERIA) as $c) {
            $v = $w[$c] ?? 1;
            if (! is_numeric($v) || (int) $v != $v || $v < 1 || $v > 10) {
                throw new BtError('invalid_weight', 'O peso de cada critério precisa ser um número inteiro de 1 a 10.');
            }
            $out[$c] = (int) $v;
        }

        return $out;
    }

    /** Soma dos 4 itens de cada critério (0 a 400 décimos). */
    private static function sums(array $scores): array
    {
        $out = [];
        foreach (self::CRITERIA as $c => [, $items]) {
            $out[$c] = array_sum(array_map(fn ($k) => (int) $scores[$k], array_keys($items)));
        }

        return $out;
    }

    /** Divisão inteira com metade para cima (valores não negativos). */
    private static function div(int $n, int $d): int
    {
        return intdiv(2 * $n + $d, 2 * $d);
    }

    /**
     * Médias de um conjunto de fichas (uma ficha ou todas as de um participante), arredondadas uma vez só.
     *
     * @param  list<array<string,int>>  $sheets  fichas em décimos
     * @return array{total: int, criteria: array<string,int>} centésimos
     */
    public static function average(array $sheets, ?array $weights = null): array
    {
        $n = count($sheets);
        if ($n === 0) {
            throw new BtError('no_sheets', 'Sem avaliações para calcular.');
        }
        $w = self::weights($weights);
        $sum = array_fill_keys(array_keys(self::CRITERIA), 0);
        foreach ($sheets as $s) {
            foreach (self::sums($s) as $c => $v) {
                $sum[$c] += $v;
            }
        }
        $total = 0;
        $criteria = [];
        foreach ($sum as $c => $v) {
            $criteria[$c] = self::div($v * 10, 4 * $n);      // décimos ×10 = centésimos; 4 itens por critério
            $total += $v * $w[$c];
        }

        return ['total' => self::div($total * 10, 4 * $n * array_sum($w)), 'criteria' => $criteria];
    }

    /** Ordem dos desempates válida e sem repetição. */
    public static function tiebreakers(?array $keys): array
    {
        return array_values(array_unique(array_filter($keys ?? self::DEFAULT_TIEBREAKERS, fn ($k) => is_string($k) && isset(self::TIEBREAKERS[$k]))));
    }

    /**
     * Classifica. Empate em tudo divide a posição (1, 1, 3).
     *
     * @param  list<array{id:int,total:int,criteria:array<string,int>,visits:int,entered:int}>  $rows
     * @return list<array{id:int,total:int,criteria:array<string,int>,visits:int,entered:int,position:int,tied:bool,tiebreak:?string}>
     *                                                                                                                                 tiebreak = desempate que separou do anterior
     */
    public static function rank(array $rows, ?array $tiebreakers = null): array
    {
        $keys = self::tiebreakers($tiebreakers);
        $why = function (array $a, array $b) use ($keys): array {
            if ($a['total'] !== $b['total']) {
                return [$b['total'] <=> $a['total'], null];
            }
            foreach ($keys as $k) {
                $c = match ($k) {
                    'visitas' => $b['visits'] <=> $a['visits'],
                    'inscricao' => $a['entered'] <=> $b['entered'],
                    default => $b['criteria'][$k] <=> $a['criteria'][$k],
                };
                if ($c !== 0) {
                    return [$c, $k];
                }
            }

            return [0, null];
        };
        usort($rows, fn ($a, $b) => $why($a, $b)[0] ?: $a['id'] <=> $b['id']);
        $out = [];
        foreach ($rows as $i => $r) {
            [$cmp, $key] = $i > 0 ? $why($rows[$i - 1], $r) : [-1, null];
            $same = $i > 0 && $cmp === 0;
            if ($same) {
                $out[$i - 1]['tied'] = true;
            }
            $out[] = $r + ['position' => $same ? $out[$i - 1]['position'] : $i + 1, 'tied' => $same, 'tiebreak' => $key];
        }

        return $out;
    }

    /**
     * Distribui jurados pelas inscrições: cada inscrição recebe até $perEntry jurados, sempre os que têm menos visitas.
     *
     * @param  int[]  $entries
     * @param  int[]  $jurors
     * @param  array<int, int[]>  $already  inscrição => jurados que já têm visita nela
     * @param  array<int, int[]>  $blocked  inscrição => jurados impedidos (donos do estabelecimento)
     * @return list<array{0:int,1:int}> [inscrição, jurado]
     */
    public static function assign(array $entries, array $jurors, int $perEntry, array $already = [], array $blocked = []): array
    {
        $load = array_fill_keys($jurors, 0);
        foreach ($already as $js) {
            foreach ($js as $j) {
                if (isset($load[$j])) {
                    $load[$j]++;
                }
            }
        }
        $out = [];
        foreach ($entries as $e) {
            $have = $already[$e] ?? [];
            $free = array_values(array_diff($jurors, $have, $blocked[$e] ?? []));
            usort($free, fn ($a, $b) => [$load[$a], $a] <=> [$load[$b], $b]);
            foreach (array_slice($free, 0, max(0, $perEntry - count($have))) as $j) {
                $out[] = [$e, $j];
                $load[$j]++;
            }
        }

        return $out;
    }
}
