<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Marcas do Carangos da Quebrada (só nomes de fabricantes, para a busca e o formulário).
 * Modelo e versão são digitados pelo anunciante; preço de referência só vem da FIPE quando
 * a integração estiver configurada. A lista pode ser editada pelo banco.
 */
class CarangosSeeder extends Seeder
{
    public function run(): void
    {
        $c = ['car'];
        $cv = ['car', 'van'];
        $m = ['motorcycle'];
        $t = ['truck'];
        $brands = [
            // [nome, tipos, popular]
            ['Chevrolet', [...$cv, 'truck'], true], ['Volkswagen', [...$cv, 'truck'], true], ['Fiat', $cv, true], ['Ford', [...$cv, 'truck'], true],
            ['Toyota', $c, true], ['Hyundai', $cv, true], ['Renault', $cv, true], ['Honda', [...$c, ...$m], true], ['Jeep', $c, true], ['Nissan', $c, true],
            ['Peugeot', $cv, false], ['Citroën', $cv, false], ['Mitsubishi', $c, false], ['Kia', $c, false], ['BYD', $c, false], ['Caoa Chery', $c, false],
            ['GWM', $c, false], ['BMW', [...$c, ...$m], false], ['Mercedes-Benz', [...$cv, 'truck'], false], ['Audi', $c, false], ['Volvo', [...$c, 'truck'], false],
            ['Land Rover', $c, false], ['Suzuki', [...$c, ...$m], false], ['RAM', $c, false], ['JAC', $c, false], ['Iveco', ['van', 'truck'], false],
            ['Scania', $t, false], ['DAF', $t, false], ['Yamaha', $m, true], ['Kawasaki', $m, false], ['Dafra', $m, false], ['Shineray', $m, false],
            ['Haojue', $m, false], ['Royal Enfield', $m, false], ['Triumph', $m, false], ['Harley-Davidson', $m, false], ['Ducati', $m, false],
            ['Outra', ['car', 'motorcycle', 'truck', 'van'], false],
        ];
        foreach ($brands as [$name, $types, $popular]) {
            DB::table('car_brands')->updateOrInsert(['slug' => Str::slug($name)], ['name' => $name, 'types' => json_encode(array_values(array_unique($types))), 'popular' => $popular, 'is_active' => true]);
        }
    }
}
