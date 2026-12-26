<?php

use App\Domains\Mecanica\Engine\BookingRules;
use App\Domains\Mecanica\Engine\MeError;
use App\Domains\Mecanica\Engine\Planner;
use App\Domains\Mecanica\Engine\Reputation;

/** Mecânicos da Quebrada (ADR-102) — motores conferidos à mão. Minutos do dia: 8h = 480, 12h = 720, 13h = 780, 18h = 1080. */
$day = fn (array $x = []) => $x + ['windows' => [[480, 720]], 'busy' => [], 'bookings' => [], 'resource_busy' => [], 'resources' => [], 'capacity' => 1, 'buffer' => 0, 'daily_limit' => null];
$eq = fn ($got, $want) => $got === $want ? [] : ['veio '.json_encode($got).', esperado '.json_encode($want)];
$error = function (callable $fn): ?string {
    try {
        $fn();
    } catch (MeError $e) {
        return $e->key;
    }

    return null;
};

return [
    // 8h às 12h, serviço de 1h30, de hora em hora: 8h, 9h e 10h (às 11h terminaria 12h30)
    'mecanicos_cabe_inteiro_na_janela' => fn () => $eq(Planner::starts($day(), 90, [], 60), [480, 540, 600]),
    // Almoço das 12h às 13h num dia de 8h às 18h: 2h de serviço não atravessa o almoço
    'mecanicos_almoco_nao_e_atravessado' => fn () => $eq(Planner::starts($day(['windows' => [[480, 1080]], 'busy' => [[720, 780]]]), 120, [], 120), [480, 600, 780, 900]),
    // Atendimento das 9h às 10h, uma vaga: sobram 8h, 10h e 11h
    'mecanicos_horario_ocupado_some' => fn () => $eq(Planner::starts($day(['bookings' => [[540, 600, []]]]), 60, [], 60), [480, 600, 660]),
    // Com 30 min de intervalo, 8h–9h encosta em 9h–10h e 10h também: só 11h
    'mecanicos_intervalo_dos_dois_lados' => fn () => $eq(Planner::starts($day(['bookings' => [[540, 600, []]], 'buffer' => 30]), 60, [], 60), [660]),
    // Duas vagas simultâneas e um atendimento: tudo livre; com dois no mesmo horário, 9h some
    'mecanicos_vagas_simultaneas' => fn () => [
        ...$eq(Planner::starts($day(['capacity' => 2, 'bookings' => [[540, 600, []]]]), 60, [], 60), [480, 540, 600, 660]),
        ...$eq(Planner::starts($day(['capacity' => 2, 'bookings' => [[540, 600, []], [540, 600, []]]]), 60, [], 60), [480, 600, 660]),
        // Dois atendimentos seguidos (9h–10h e 10h–11h) ocupam só uma vaga por vez: um serviço de 2h às 9h cabe
        ...$eq(Planner::reserve($day(['capacity' => 2, 'bookings' => [[540, 600, []], [600, 660, []]]]), 540, 120, []), []),
    ],
    // Um elevador só: às 9h está ocupado, mesmo com 3 vagas. Dois elevadores: usa o que sobrou
    'mecanicos_mesmo_elevador_nao_repete' => fn () => [
        ...$eq(Planner::starts($day(['capacity' => 3, 'resources' => [7 => 'lift'], 'bookings' => [[540, 600, [7]]]]), 60, ['lift' => 1], 60), [480, 600, 660]),
        ...$eq(Planner::reserve($day(['capacity' => 3, 'resources' => [7 => 'lift', 8 => 'lift'], 'bookings' => [[540, 600, [7]]]]), 540, 60, ['lift' => 1]), [8]),
        ...$eq(Planner::reserve($day(['capacity' => 3, 'resources' => [7 => 'lift', 3 => 'mechanic']]), 540, 60, ['lift' => 1, 'mechanic' => 1]), [7, 3]),
    ],
    // Mecânico de folga de manhã até 10h: 8h e 9h somem para quem precisa dele
    'mecanicos_folga_do_mecanico' => fn () => $eq(Planner::starts($day(['resources' => [3 => 'mechanic'], 'resource_busy' => [3 => [[0, 600]]]]), 60, ['mechanic' => 1], 60), [600, 660]),
    'mecanicos_recurso_inexistente_nao_oferece' => fn () => $eq(Planner::starts($day(), 60, ['lift' => 1], 60), []),
    'mecanicos_limite_do_dia' => fn () => $eq(Planner::starts($day(['capacity' => 5, 'daily_limit' => 1, 'bookings' => [[480, 540, []]]]), 60, [], 60), []),
    // Antecedência: agora + 12 h cai às 9h30 (570) → 10h e 11h
    'mecanicos_antecedencia' => fn () => [...$eq(Planner::starts($day(), 60, [], 60, 570), [600, 660]), ...$eq(Planner::reserve($day(), 540, 60, [], 570), null)],
    'mecanicos_reserva_fora_da_janela' => fn () => $eq(Planner::reserve($day(), 690, 60, []), null),

    'mecanicos_regras_padrao' => fn () => $eq(BookingRules::normalize([]), ['step_min' => 30, 'buffer_min' => 0, 'min_notice_hours' => 12, 'max_days' => 30, 'capacity' => 1, 'cancel_hours' => 12,
        'daily_limit' => null, 'auto_confirm' => false, 'week' => null, 'lunch' => null]),
    'mecanicos_regras_invalidas' => fn () => [...$eq($error(fn () => BookingRules::normalize(['capacity' => 0])), 'invalid_rule'), ...$eq($error(fn () => BookingRules::normalize(['lunch' => ['13:00', '12:00']])), 'invalid_rule'),
        ...$eq($error(fn () => BookingRules::normalize(['week' => ['mon' => [['08:00', '12:00'], ['11:00', '18:00']]]])), 'invalid_week')],

    // (5+5+4+5+4)/5 = 4,60
    'mecanicos_media_da_avaliacao' => fn () => [...$eq(Reputation::score(['service' => 5, 'quality' => 5, 'deadline' => 4, 'organization' => 5, 'value' => 4]), 460),
        ...$eq($error(fn () => Reputation::score(['service' => 5, 'quality' => 5, 'deadline' => 0, 'organization' => 5, 'value' => 4])), 'invalid_score')],
    // (4,60 + 3,00 + 5,00) / 3 = 4,20
    'mecanicos_media_da_oficina' => fn () => [...$eq(Reputation::average([460, 300, 500]), 420), ...$eq(Reputation::average([]), null)],
    // 3 pedidos em 80 visitas = 3,75%
    'mecanicos_conversao' => fn () => [...$eq(Reputation::conversion(3, 80), 375), ...$eq(Reputation::conversion(2, 0), null)],
];
