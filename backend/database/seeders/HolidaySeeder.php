<?php

namespace Database\Seeders;

use App\Domains\Schedule\Models\Holiday;
use Illuminate\Database\Seeder;

/**
 * Apenas os feriados NACIONAIS de data fixa definidos em lei federal (ano atual e seguinte).
 * Feriados móveis, distritais e municipais devem ser cadastrados no painel a partir de fonte oficial.
 */
class HolidaySeeder extends Seeder
{
    private const FIXED = [
        '01-01' => 'Confraternização Universal',
        '04-21' => 'Tiradentes',
        '05-01' => 'Dia do Trabalho',
        '09-07' => 'Independência do Brasil',
        '10-12' => 'Nossa Senhora Aparecida',
        '11-02' => 'Finados',
        '11-15' => 'Proclamação da República',
        '11-20' => 'Dia Nacional de Zumbi e da Consciência Negra',
        '12-25' => 'Natal',
    ];

    public function run(): void
    {
        foreach ([now()->year, now()->year + 1] as $year) {
            foreach (self::FIXED as $md => $name) {
                Holiday::updateOrCreate(
                    ['date' => "{$year}-{$md}", 'scope' => 'national', 'state_id' => null, 'municipality_id' => null],
                    ['name' => $name, 'source' => 'Legislação federal (feriados nacionais de data fixa)'],
                );
            }
        }
    }
}
