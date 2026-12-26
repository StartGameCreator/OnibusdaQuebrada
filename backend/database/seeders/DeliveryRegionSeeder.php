<?php

namespace Database\Seeders;

use App\Domains\Delivery\Support\DlRegion;
use Illuminate\Database\Seeder;

/** Cidades iniciais do Delivery Food (ADR-107). Em banco novo os municípios só existem depois da migração. */
class DeliveryRegionSeeder extends Seeder
{
    public function run(): void
    {
        DlRegion::install();
    }
}
