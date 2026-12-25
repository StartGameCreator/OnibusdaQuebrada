<?php

namespace Database\Seeders;

use App\Domains\Botecos\Support\BtRegion;
use Illuminate\Database\Seeder;

/** Cidades iniciais do Botecos (ADR-101). Em banco novo os municípios só existem depois da migração. */
class BotecosRegionSeeder extends Seeder
{
    public function run(): void
    {
        BtRegion::install();
    }
}
