<?php

namespace Database\Seeders;

use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\Permission;
use App\Domains\Identity\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    private const PERMISSIONS = [
        'companies.manage' => 'Gerenciar todas as empresas',
        'company.own.manage' => 'Gerenciar a própria empresa',
        'members.review' => 'Aprovar vínculos profissionais',
        'vehicles.manage' => 'Gerenciar veículos',
        'vehicles.request' => 'Solicitar cadastro de veículo',
        'fleet.monitor' => 'Monitorar frota em tempo real',
        'lines.manage' => 'Gerenciar linhas e itinerários',
        'schedules.manage' => 'Gerenciar horários',
        'tracking.operate' => 'Transmitir localização do veículo',
        'dashboard.view' => 'Ver painel administrativo',
        'geography.manage' => 'Gerenciar cadastro geográfico',
        'stops.manage' => 'Gerenciar pontos de ônibus e sequência de paradas',
        'occurrences.report' => 'Registrar e confirmar ocorrências na via',
        'occurrences.moderate' => 'Validar ocorrências como oficiais ou descartá-las',
        'commercial.manage' => 'Gerenciar planos, anunciantes, campanhas e cobranças',
        'advertising.self' => 'Gerenciar as próprias campanhas publicitárias',
        'radio.manage' => 'Gerenciar a rádio web',
        'radio.chat.moderate' => 'Moderar as salas de bate-papo da rádio',
        'news.write' => 'Escrever matérias do portal de notícias',
        'news.publish' => 'Revisar e publicar matérias do portal de notícias',
        'marcenaria.manage' => 'Administrar o Marceneiros da Quebrada (marcenarias, regras comerciais e planos)',
        'botecos.coordinate' => 'Coordenar o Botecos da Quebrada em um município (cadastros, visitas e notícias locais)',
        'tv.edit' => 'Editar programas e a grade da TV da Quebrada',
        'tv.contribute' => 'Enviar programas para a TV da Quebrada',
        'delivery.manage' => 'Administrar o Delivery Food da Quebrada (lojas, entregadores, pedidos e comissões)',
        'mecanicos.manage' => 'Administrar o Mecânicos da Quebrada (oficinas, moderação e agendamentos)',
        'botecos.manage' => 'Administrar o Botecos da Quebrada (guia, patrocinadores e concurso)',
        'culture.advise' => 'Atender projetos de incentivo à cultura (assessoria)',
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $slug => $name) {
            Permission::updateOrCreate(['slug' => $slug], ['name' => $name]);
        }

        foreach (RoleSlug::cases() as $case) {
            $role = Role::updateOrCreate(['slug' => $case->value], ['name' => $case->label()]);
            $perms = $case->defaultPermissions();
            if ($perms !== ['*']) {
                $role->permissions()->sync(Permission::whereIn('slug', $perms)->pluck('id'));
            }
        }
    }
}
