<?php

use App\Domains\Botecos\Engine\BtError;
use App\Domains\Botecos\Engine\Hours;
use App\Domains\Botecos\Engine\Scoring;

/** Botecos da Quebrada (ADR-100) — motores conferidos à mão. */
$sheet = function (array $e, array $o, array $a, array $c): array {
    $keys = array_merge(...array_map(fn ($x) => array_keys($x[1]), array_values(Scoring::CRITERIA)));

    return array_combine($keys, [...$e, ...$o, ...$a, ...$c]);
};
$error = function (callable $fn): ?string {
    try {
        $fn();
    } catch (BtError $e) {
        return $e->key;
    }

    return null;
};

return [
    'botecos_media_da_ficha' => function () use ($sheet) {
        $f = [];
        // 10,0 · 8,0 · (6+7+8+9)/4 = 7,5 · (9,5+9+9+8,5)/4 = 9,0 → 34,5/4 = 8,625 → 8,63
        $s = Scoring::normalize($sheet([10, 10, 10, 10], [8, 8, 8, 8], [6, 7, 8, 9], ['9.5', 9, 9, 8.5]));
        $r = Scoring::average([$s]);
        $r === ['total' => 863, 'criteria' => ['estabelecimento' => 1000, 'organizacao' => 800, 'atendimento' => 750, 'cardapio' => 900]] || $f[] = json_encode($r);
        // Cardápio com peso 2: (10 + 8 + 7,5 + 18) / 5 = 8,70
        Scoring::average([$s], ['cardapio' => 2])['total'] === 870 || $f[] = 'peso';
        // Duas fichas: (8,625 + 8,0) / 2 = 8,3125 → 8,31 (arredondar ficha por ficha daria 8,32)
        $b = Scoring::normalize($sheet([8, 8, 8, 8], [8, 8, 8, 8], [8, 8, 8, 8], [8, 8, 8, 8]));
        Scoring::average([$s, $b])['total'] === 831 || $f[] = 'duas fichas: '.Scoring::average([$s, $b])['total'];
        $z = Scoring::normalize($sheet([0, 0, 0, 0], [0, 0, 0, 0], [0, 0, 0, 0], [0, 0, 0, 0]));
        Scoring::average([$z])['total'] === 0 || $f[] = 'zero vale como nota';

        return $f;
    },
    'botecos_ficha_invalida' => function () use ($sheet, $error) {
        $f = [];
        $ok = $sheet([8, 8, 8, 8], [8, 8, 8, 8], [8, 8, 8, 8], [8, 8, 8, 8]);
        foreach ([[10.5, 'invalid_score'], [-1, 'invalid_score'], [7.3, 'invalid_score'], ['', 'missing_score'], ['oito', 'missing_score']] as [$v, $want]) {
            $got = $error(fn () => Scoring::normalize(['qualidade' => $v] + $ok));
            $got === $want || $f[] = json_encode($v)." → {$got}";
        }
        $error(fn () => Scoring::normalize(array_diff_key($ok, ['limpeza' => 1]))) === 'missing_score' || $f[] = 'item faltando';
        $error(fn () => Scoring::weights(['cardapio' => 0])) === 'invalid_weight' || $f[] = 'peso zero';
        $error(fn () => Scoring::average([])) === 'no_sheets' || $f[] = 'sem fichas';

        return $f;
    },
    'botecos_classificacao_e_desempate' => function () {
        $f = [];
        $row = fn (int $id, int $t, int $card, int $visits = 2, int $in = 100) => ['id' => $id, 'total' => $t, 'criteria' => ['estabelecimento' => 800, 'organizacao' => 800, 'atendimento' => 800, 'cardapio' => $card], 'visits' => $visits, 'entered' => $in];
        $rows = [$row(5, 700, 700), $row(1, 863, 900), $row(4, 800, 800), $row(2, 863, 950), $row(3, 800, 800)];
        $r = Scoring::rank($rows);
        array_column($r, 'position', 'id') === [2 => 1, 1 => 2, 3 => 3, 4 => 3, 5 => 5] || $f[] = json_encode(array_column($r, 'position', 'id'));
        $r[1]['tiebreak'] === 'cardapio' || $f[] = 'motivo do desempate';
        [$r[2]['tied'], $r[3]['tied'], $r[4]['tied'], $r[0]['tied']] === [true, true, false, false] || $f[] = 'marcação de empate';
        // Outra regra da edição: mais visitas e depois inscrição mais antiga
        $r = Scoring::rank([$row(1, 800, 900, 2, 50), $row(2, 800, 700, 3, 90), $row(3, 800, 700, 2, 40)], ['visitas', 'inscricao']);
        array_column($r, 'id') === [2, 3, 1] || $f[] = 'visitas/inscrição: '.json_encode(array_column($r, 'id'));
        Scoring::tiebreakers(['x', 'cardapio', 'cardapio']) === ['cardapio'] || $f[] = 'desempate desconhecido';

        return $f;
    },
    'botecos_distribuicao_de_jurados' => function () {
        $f = [];
        $r = Scoring::assign([1, 2, 3], [10, 20, 30], 2);
        $r === [[1, 10], [1, 20], [2, 30], [2, 10], [3, 20], [3, 30]] || $f[] = json_encode($r);
        // 1 já tem o 10; 20 é dono do 1; só o 30 pode
        $r = Scoring::assign([1], [10, 20, 30], 3, [1 => [10]], [1 => [20]]);
        $r === [[1, 30]] || $f[] = 'bloqueio: '.json_encode($r);

        return $f;
    },
    'botecos_horario_que_vira_a_madrugada' => function () use ($error) {
        $f = [];
        $w = Hours::normalizeWeek(['fri' => [['18:00', '02:00']], 'sat' => [['18:00', '23:00'], ['11:00', '15:00']]]);
        $w['sat'] === [['11:00', '15:00'], ['18:00', '23:00']] || $f[] = 'ordem';
        Hours::status($w, 'fri', 1200) === ['open' => true, 'until' => '02:00', 'next_day' => null, 'next_at' => null] || $f[] = 'sexta 20h';
        Hours::status($w, 'sat', 90)['open'] || $f[] = 'sábado 1h30 ainda é a sexta';
        $s = Hours::status($w, 'sat', 120);
        ($s['open'] === false && $s['next_day'] === 'sat' && $s['next_at'] === '11:00') || $f[] = 'fecha às 2h: '.json_encode($s);
        $s = Hours::status($w, 'sun', 600);
        ($s['next_day'] === 'fri' && $s['next_at'] === '18:00') || $f[] = 'próxima abertura: '.json_encode($s);
        Hours::status(Hours::normalizeWeek(['mon' => [['00:00', '24:00']]]), 'mon', 1439)['open'] || $f[] = '24 horas';
        $error(fn () => Hours::normalizeWeek(['mon' => [['09:00', '12:00'], ['11:00', '13:00']]])) === 'invalid_week' || $f[] = 'sobreposição';
        $error(fn () => Hours::normalizeWeek(['mon' => [['9h', '12:00']]])) === 'invalid_time' || $f[] = 'formato';

        return $f;
    },
];
