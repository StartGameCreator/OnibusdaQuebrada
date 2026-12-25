<?php

namespace Tests\Unit;

use App\Domains\Carangos\Support\VehicleModels;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Nomes reais da Tabela FIPE (24/12/2026) separados em modelo e versão. */
class VehicleModelsTest extends TestCase
{
    public static function names(): array
    {
        return [
            ['car', 'COMPASS LIMITED 2.0 4x2 Flex 16V Aut.', 'Compass', 'LIMITED 2.0 4x2 Flex 16V Aut.'],
            ['car', 'Grand Cherokee Laredo 3.6 4x4 V6 Aut.', 'Grand Cherokee', 'Laredo 3.6 4x4 V6 Aut.'],
            ['car', 'Gol 1.0 Plus 16v 4p', 'Gol', '1.0 Plus 16v 4p'],
            ['car', 'HB20S Comfort 1.0', 'HB20S', 'Comfort 1.0'],
            ['car', 'CR-V LX 2.0', 'CR-V', 'LX 2.0'],
            ['car', 'Corolla Cross XRE 2.0', 'Corolla Cross', 'XRE 2.0'],
            ['car', 'Range R. Sport HSE 3.0', 'Range Rover Sport', 'HSE 3.0'],
            ['car', '320iA 2.0 TB', '320i', '2.0 TB'],
            ['car', 'Haval H6 GT 1.5', 'Haval H6', 'GT 1.5'],
            ['motorcycle', 'CG 160 TITAN', 'CG 160', 'TITAN'],
            ['motorcycle', 'NXR 160 BROS ESDD', 'NXR 160 Bros', 'ESDD'],
            ['motorcycle', 'BIZ 125 EX/ 125 EX FLEX', 'Biz 125', 'EX/ 125 EX FLEX'],
            ['motorcycle', 'MT-03 321 ABS', 'MT-03', '321 ABS'],
            ['truck', 'Atego 1719 2p', 'Atego 1719', '2p'],
        ];
    }

    #[DataProvider('names')]
    public function test_splits_model_and_version(string $type, string $fipe, string $model, string $version): void
    {
        $this->assertSame([$model, $version], VehicleModels::split($type, $fipe));
    }

    public function test_groups_spellings_and_keeps_every_version_distinct(): void
    {
        $row = fn ($code, $name) => ['code' => $code, 'brand' => '21', 'name' => $name];
        $g = VehicleModels::group('car', [$row('1', 'UNO WAY 1.0'), $row('2', 'Uno Way 1.0'), $row('3', 'Argo Drive 1.0')]);
        $this->assertSame(['Argo', 'Uno'], array_column($g, 'name'));
        $this->assertSame(['UNO WAY 1.0', 'Uno Way 1.0'], array_column($g[1]['versions'], 'name'));
    }

    public function test_finds_the_fipe_brand(): void
    {
        $brands = [['code' => '23', 'name' => 'GM - Chevrolet'], ['code' => '59', 'name' => 'VW - VolksWagen'], ['code' => '13', 'name' => 'Citroën'], ['code' => '245', 'name' => 'Caoa Chery'], ['code' => '161', 'name' => 'Caoa Chery/Chery']];
        $this->assertSame(['23'], VehicleModels::brandCodes('chevrolet', $brands));
        $this->assertSame(['59'], VehicleModels::brandCodes('volkswagen', $brands));
        $this->assertSame(['13'], VehicleModels::brandCodes('citroen', $brands));
        $this->assertSame(['245', '161'], VehicleModels::brandCodes('caoa-chery', $brands));
        $this->assertSame([], VehicleModels::brandCodes('outra', $brands));
    }
}
