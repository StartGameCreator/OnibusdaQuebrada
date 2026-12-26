<?php

namespace App\Domains\Identity\Enums;

/** Os 22 perfis do sistema. Slugs em inglês, rótulos em português. */
enum RoleSlug: string
{
    case SuperAdmin = 'super_admin';
    case RegionalAdmin = 'regional_admin';
    case TransportCompany = 'transport_company';
    case FleetManager = 'fleet_manager';
    case Inspector = 'inspector';
    case Driver = 'driver';
    case Conductor = 'conductor';
    case Passenger = 'passenger';
    case Advertiser = 'advertiser';
    case CommercialManager = 'commercial_manager';
    case Moderator = 'moderator';
    case RadioAdmin = 'radio_admin';
    case NewsEditor = 'news_editor';
    case NewsReporter = 'news_reporter';
    case CultureAdvisor = 'culture_advisor';
    case WoodworkAdmin = 'woodwork_admin';
    case BotecoAdmin = 'boteco_admin';
    case BotecoCoordinator = 'boteco_coordinator';
    case MechanicAdmin = 'mechanic_admin';
    case DeliveryAdmin = 'delivery_admin';
    case TvEditor = 'tv_editor';
    case TvContributor = 'tv_contributor';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Superadministrador',
            self::RegionalAdmin => 'Administrador regional',
            self::TransportCompany => 'Empresa de transporte',
            self::FleetManager => 'Gestor de frota',
            self::Inspector => 'Fiscal de operação',
            self::Driver => 'Motorista',
            self::Conductor => 'Cobrador',
            self::Passenger => 'Passageiro',
            self::Advertiser => 'Lojista anunciante',
            self::CommercialManager => 'Gestor comercial',
            self::Moderator => 'Moderador',
            self::RadioAdmin => 'Administrador da rádio web',
            self::NewsEditor => 'Editor do portal de notícias',
            self::NewsReporter => 'Repórter do portal de notícias',
            self::CultureAdvisor => 'Assessor de projetos culturais',
            self::WoodworkAdmin => 'Administrador do Marceneiros da Quebrada',
            self::BotecoAdmin => 'Administrador do Botecos da Quebrada',
            self::BotecoCoordinator => 'Coordenador municipal do Botecos',
            self::MechanicAdmin => 'Administrador do Mecânicos da Quebrada',
            self::DeliveryAdmin => 'Administrador do Delivery Food da Quebrada',
            self::TvEditor => 'Editor da TV da Quebrada',
            self::TvContributor => 'Colaborador da TV da Quebrada',
        };
    }

    /** Perfis que o próprio usuário pode solicitar no cadastro (todos exigem aprovação, exceto passageiro). */
    public static function selfRequestable(): array
    {
        return [self::Passenger, self::Driver, self::Conductor, self::FleetManager, self::TransportCompany, self::Advertiser];
    }

    /** Permissões padrão de cada papel. */
    public function defaultPermissions(): array
    {
        return match ($this) {
            self::SuperAdmin => ['*'],
            self::RegionalAdmin => ['companies.manage', 'members.review', 'vehicles.manage', 'lines.manage', 'schedules.manage', 'dashboard.view', 'geography.manage', 'occurrences.moderate', 'stops.manage'],
            self::TransportCompany => ['company.own.manage', 'members.review', 'vehicles.manage', 'fleet.monitor'],
            self::FleetManager => ['vehicles.manage', 'fleet.monitor', 'members.review'],
            self::Inspector => ['fleet.monitor', 'occurrences.report', 'occurrences.moderate'],
            self::Driver, self::Conductor => ['tracking.operate', 'vehicles.request', 'occurrences.report'],
            self::Passenger => [],
            self::Advertiser => ['advertising.self'],
            self::CommercialManager => ['dashboard.view', 'commercial.manage'],
            self::Moderator => ['occurrences.moderate', 'radio.chat.moderate'],
            self::RadioAdmin => ['radio.manage', 'radio.chat.moderate'],
            self::NewsEditor => ['news.write', 'news.publish'],
            self::NewsReporter => ['news.write'],
            self::CultureAdvisor => ['culture.advise'],
            self::WoodworkAdmin => ['marcenaria.manage', 'dashboard.view'],
            self::BotecoAdmin => ['botecos.manage'],
            self::MechanicAdmin => ['mecanicos.manage'],
            self::DeliveryAdmin => ['delivery.manage'],
            self::TvEditor => ['tv.edit'],
            // Só os próprios programas; a publicação depende da aprovação (tv_settings.require_approval)
            self::TvContributor => ['tv.contribute'],
            // Só nos municípios do vínculo (role_user.municipality_id). As reportagens passam pela revisão da redação
            self::BotecoCoordinator => ['botecos.coordinate', 'news.write'],
        };
    }
}
