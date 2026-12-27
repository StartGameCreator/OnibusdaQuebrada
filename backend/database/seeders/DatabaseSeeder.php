<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            GeographySeeder::class,
            BotecosRegionSeeder::class,
            MecanicosRegionSeeder::class,
            DeliveryRegionSeeder::class,
            ServiceCalendarSeeder::class,
            HolidaySeeder::class,
            AdvertisingSeeder::class,
            RadioChatSeeder::class,
            NewsCategorySeeder::class,
            GambirasSeeder::class,
            CarangosSeeder::class,
            ProsSeeder::class,
            MarcenariaSeeder::class,
            SuperAdminSeeder::class,
        ]);

        // Dados de demonstração NUNCA em produção
        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
            $this->call(MarcenariaDemoSeeder::class);
        }
    }
}
