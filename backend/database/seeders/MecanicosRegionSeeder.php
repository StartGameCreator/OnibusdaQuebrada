<?php

namespace Database\Seeders;

use App\Domains\Mecanica\Support\MeRegion;
use Illuminate\Database\Seeder;

/** Cidades iniciais do Mecânicos (ADR-102). Em banco novo os municípios só existem depois da migração. */
class MecanicosRegionSeeder extends Seeder
{
    public function run(): void
    {
        MeRegion::install();
    }
}
