<?php

namespace Database\Seeders;

use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Models\State;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Cadastro geográfico inicial (dinâmico: novos municípios/RAs entram pelo painel).
 * Códigos IBGE de municípios do Entorno ficam nulos até conferência com a tabela oficial do IBGE.
 */
class GeographySeeder extends Seeder
{
    /** Regiões Administrativas do DF (35, conforme legislação distrital vigente — conferir em atualizações). */
    private const DF_ADMINISTRATIVE_REGIONS = [
        'Plano Piloto', 'Gama', 'Taguatinga', 'Brazlândia', 'Sobradinho', 'Planaltina', 'Paranoá',
        'Núcleo Bandeirante', 'Ceilândia', 'Guará', 'Cruzeiro', 'Samambaia', 'Santa Maria', 'São Sebastião',
        'Recanto das Emas', 'Lago Sul', 'Riacho Fundo', 'Lago Norte', 'Candangolândia', 'Águas Claras',
        'Riacho Fundo II', 'Sudoeste/Octogonal', 'Varjão', 'Park Way', 'SCIA/Estrutural', 'Sobradinho II',
        'Jardim Botânico', 'Itapoã', 'SIA', 'Vicente Pires', 'Fercal', 'Sol Nascente/Pôr do Sol',
        'Arniqueira', 'Arapoanga', 'Água Quente',
    ];

    /** Municípios goianos do Entorno contemplados inicialmente. */
    private const GO_MUNICIPALITIES = [
        'Valparaíso de Goiás', 'Cidade Ocidental', 'Luziânia', 'Novo Gama', 'Águas Lindas de Goiás',
        'Santo Antônio do Descoberto', 'Formosa', 'Planaltina de Goiás', 'Cristalina',
    ];

    public function run(): void
    {
        $df = State::updateOrCreate(['uf' => 'DF'], ['name' => 'Distrito Federal', 'ibge_code' => '53']);
        $go = State::updateOrCreate(['uf' => 'GO'], ['name' => 'Goiás', 'ibge_code' => '52']);

        $brasilia = Municipality::updateOrCreate(['slug' => 'brasilia-df'], [
            'state_id' => $df->id,
            'name' => 'Brasília',
            'ibge_code' => '5300108',
            'is_federal_district' => true,
            'center_lat' => -15.7939,
            'center_lng' => -47.8828,
        ]);

        foreach (self::DF_ADMINISTRATIVE_REGIONS as $name) {
            AdministrativeRegion::updateOrCreate(
                ['slug' => 'df-'.Str::slug($name)],
                ['municipality_id' => $brasilia->id, 'name' => $name],
            );
        }

        foreach (self::GO_MUNICIPALITIES as $name) {
            Municipality::updateOrCreate(['slug' => Str::slug($name).'-go'], [
                'state_id' => $go->id,
                'name' => $name,
            ]);
        }
    }
}
