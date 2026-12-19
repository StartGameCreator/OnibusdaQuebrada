<?php

namespace Database\Seeders;

use App\Domains\Schedule\Models\ServiceCalendar;
use Illuminate\Database\Seeder;

/** Calendários-base (estrutura, não horários oficiais). */
class ServiceCalendarSeeder extends Seeder
{
    public function run(): void
    {
        $weekdays = ['monday' => true, 'tuesday' => true, 'wednesday' => true, 'thursday' => true, 'friday' => true];

        ServiceCalendar::updateOrCreate(['code' => 'DU'], ['name' => 'Dias úteis', ...$weekdays]);
        ServiceCalendar::updateOrCreate(['code' => 'SAB'], ['name' => 'Sábados', 'saturday' => true]);
        ServiceCalendar::updateOrCreate(['code' => 'DOM'], ['name' => 'Domingos', 'sunday' => true]);
        ServiceCalendar::updateOrCreate(['code' => 'FER'], ['name' => 'Feriados', 'holidays' => true]);
    }
}
