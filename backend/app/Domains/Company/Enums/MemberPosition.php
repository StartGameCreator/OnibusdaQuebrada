<?php

namespace App\Domains\Company\Enums;

enum MemberPosition: string
{
    case Owner = 'owner';
    case FleetManager = 'fleet_manager';
    case Inspector = 'inspector';
    case Driver = 'driver';
    case Conductor = 'conductor';

    /** Cargos que podem transmitir GPS de um veículo. */
    public static function operators(): array
    {
        return [self::Driver->value, self::Conductor->value];
    }

    /** Cargos que gerenciam a empresa (aprovar membros, frota). */
    public static function managers(): array
    {
        return [self::Owner->value, self::FleetManager->value];
    }
}
