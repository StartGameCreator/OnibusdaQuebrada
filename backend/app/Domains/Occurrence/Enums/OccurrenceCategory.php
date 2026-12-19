<?php

namespace App\Domains\Occurrence\Enums;

enum OccurrenceCategory: string
{
    case Congestion = 'congestion';
    case Accident = 'accident';
    case BrokenBus = 'broken_bus';
    case RouteChange = 'route_change';
    case RoadBlocked = 'road_blocked';
    case Delay = 'delay';
    case Strike = 'strike';
    case TerminalUnavailable = 'terminal_unavailable';
    case DamagedStop = 'damaged_stop';
    case Accessibility = 'accessibility';
    case LostItem = 'lost_item';
    case RoadHazard = 'road_hazard'; // queda de árvore/carga, buraco, alagamento, objeto na pista
    case Assistance = 'assistance'; // pedido de assistência (mecânica, médica, segurança)
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Congestion => 'Congestionamento',
            self::Accident => 'Acidente',
            self::BrokenBus => 'Ônibus quebrado',
            self::RouteChange => 'Alteração de itinerário',
            self::RoadBlocked => 'Via interditada',
            self::Delay => 'Atraso',
            self::Strike => 'Paralisação',
            self::TerminalUnavailable => 'Terminal indisponível',
            self::DamagedStop => 'Ponto de ônibus danificado',
            self::Accessibility => 'Problema de acessibilidade',
            self::LostItem => 'Objeto perdido',
            self::RoadHazard => 'Queda ou obstáculo na pista',
            self::Assistance => 'Pedido de assistência',
            self::Other => 'Outra ocorrência',
        };
    }

    /** Validade padrão do alerta, em minutos (expira sozinho). */
    public function ttlMinutes(): int
    {
        return match ($this) {
            self::Congestion, self::Delay => 45,
            self::Accident, self::RoadHazard, self::BrokenBus => 90,
            self::RoadBlocked, self::RouteChange => 240,
            self::Strike, self::TerminalUnavailable => 480,
            self::DamagedStop, self::Accessibility => 7 * 24 * 60,
            self::LostItem, self::Other => 120,
            self::Assistance => 120,
        };
    }

    /** Categorias que geram alerta sonoro para motoristas próximos. */
    public function isRoadAlert(): bool
    {
        return in_array($this, [self::Accident, self::RoadHazard, self::RoadBlocked, self::Congestion, self::BrokenBus, self::Assistance], true);
    }

    /** Situações atípicas que a central da empresa deve tratar com prioridade. */
    public function isUrgent(): bool
    {
        return in_array($this, [self::Accident, self::Assistance, self::BrokenBus], true);
    }
}
