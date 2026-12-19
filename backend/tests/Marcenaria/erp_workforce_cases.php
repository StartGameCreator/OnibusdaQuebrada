<?php

use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Workforce;

/** Gestão de pessoas (ADR-081) — contas à mão. */
return [
    'duracao_e_sobreposicao' => function () {
        $f = [];
        Workforce::minutes('07:30', '11:45') === 255 || $f[] = '07:30→11:45 = 4h15 = 255 min';
        Workforce::minutes('13:00:00', '17:00:00') === 240 || $f[] = 'com segundos';
        foreach ([['11:00', '10:00', 'bad_interval'], ['10:00', '10:00', 'bad_interval'], ['06:00', '22:30', 'too_long'], ['25:00', '26:00', 'bad_time']] as [$a, $b, $k]) {
            try {
                Workforce::minutes($a, $b);
                $f[] = "{$a}-{$b} deveria falhar";
            } catch (EngineError $e) {
                $e->key === $k || $f[] = "{$a}-{$b}: {$e->key}";
            }
        }
        $others = [['id' => 1, 'start' => '08:00', 'end' => '10:00'], ['id' => 2, 'start' => '10:00', 'end' => '12:00'], ['id' => 3, 'start' => null, 'end' => null], ['id' => 4, 'start' => '13:00:00', 'end' => '14:00:00']];
        Workforce::overlaps('09:30', '10:30', $others) === [1, 2] || $f[] = '09:30–10:30 cruza 1 e 2';
        Workforce::overlaps('12:00', '13:00', $others) === [] || $f[] = 'encostar não é sobreposição';
        Workforce::overlaps('13:30', '13:45', $others) === [4] || $f[] = 'dentro do 4';

        return $f;
    },
    'disponivel_custo_ocupacao' => function () {
        $f = [];
        // dezembro/2026: dia 1 é terça; seg–sex de 1 a 31 = 23 dias úteis
        Workforce::available('2026-12-01', '2026-12-31', [1, 2, 3, 4, 5], 480) === 23 * 480 || $f[] = '23 dias × 8 h: '.Workforce::available('2026-12-01', '2026-12-31', [1, 2, 3, 4, 5], 480);
        Workforce::available('2026-12-14', '2026-12-20', [1, 2, 3, 4, 5, 6], 528) === 6 * 528 || $f[] = 'semana seg–sáb';
        Workforce::laborCost(90, 3000) === 4500 || $f[] = '1h30 a R$ 30/h = R$ 45';
        Workforce::laborCost(7, 1000) === 117 || $f[] = '7 min a R$ 10/h = 116,67 → 117';
        Workforce::laborCost(60, null) === null || $f[] = 'sem custo/hora = null';
        Workforce::laborCost(0, null) === 0 || $f[] = 'sem horas = 0';
        Workforce::utilizationBp(8280, 11040) === 7500 || $f[] = '138 h de 184 h = 75%';
        Workforce::utilizationBp(1, 3) === 3333 || $f[] = '1/3 = 33,33%';
        Workforce::utilizationBp(10, 0) === null || $f[] = 'sem disponível';

        return $f;
    },
    'validade_e_planilha_da_folha' => function () {
        $f = [];
        Workforce::validity('2026-12-17', '2026-12-18') === 'expired' || $f[] = 'vencido';
        Workforce::validity('2027-01-17', '2026-12-18') === 'expiring' || $f[] = '30 dias = vencendo';
        Workforce::validity('2027-01-18', '2026-12-18') === 'ok' || $f[] = '31 dias = ok';
        Workforce::validity(null, '2026-12-18') === 'none' || $f[] = 'sem validade';
        Workforce::cell('=HYPERLINK("x")') === '"\'=HYPERLINK(""x"")"' || $f[] = 'fórmula protegida: '.Workforce::cell('=HYPERLINK("x")');
        Workforce::cell('Silva; Ltda') === '"Silva; Ltda"' || $f[] = 'separador entre aspas';
        $csv = Workforce::payrollCsv('2026-12', [['name' => 'Beto', 'payroll_ref' => 'M-12', 'document_masked' => '***.456.789-**', 'minutes' => 8285, 'bonus_cents' => 15000, 'reimbursement_cents' => 4790]]);
        $lines = explode("\r\n", trim($csv, "\u{FEFF}\r\n"));
        ($lines[1] ?? '') === '2026-12;Beto;M-12;***.456.789-**;138:05;150,00;47,90' || $f[] = 'linha: '.($lines[1] ?? '');

        return $f;
    },
];
