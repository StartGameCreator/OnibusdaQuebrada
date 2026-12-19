<?php

namespace App\Domains\Schedule\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceCalendar extends Model
{
    public const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];

    protected $fillable = [
        'code', 'name', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday',
        'holidays', 'starts_on', 'ends_on',
    ];

    protected function casts(): array
    {
        return array_fill_keys([...self::DAYS, 'holidays'], 'boolean') + ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    /** Indica se o calendário opera na data (feriados exigem informação externa). */
    public function runsOn(CarbonInterface $date, bool $isHoliday = false): bool
    {
        if ($this->starts_on && $date->lt($this->starts_on)) {
            return false;
        }
        if ($this->ends_on && $date->gt($this->ends_on)) {
            return false;
        }
        if ($isHoliday) {
            return (bool) $this->holidays;
        }

        return (bool) $this->{strtolower($date->englishDayOfWeek)};
    }
}
