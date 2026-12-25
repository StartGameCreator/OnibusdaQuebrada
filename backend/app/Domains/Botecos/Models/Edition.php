<?php

namespace App\Domains\Botecos\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Edição do concurso (ADR-100). */
class Edition extends Model
{
    protected $table = 'bt_editions';

    protected $fillable = ['slug', 'name', 'year', 'summary', 'rules', 'municipality_id', 'entries_from', 'entries_until', 'visits_from', 'visits_until', 'status', 'live_ranking', 'min_visits', 'weights', 'tiebreakers', 'cover_path', 'results_at'];

    protected function casts(): array
    {
        return ['entries_from' => 'date:Y-m-d', 'entries_until' => 'date:Y-m-d', 'visits_from' => 'date:Y-m-d', 'visits_until' => 'date:Y-m-d', 'live_ranking' => 'boolean', 'weights' => 'array', 'tiebreakers' => 'array', 'results_at' => 'datetime'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function categories(): HasMany
    {
        return $this->hasMany(EditionCategory::class)->orderBy('position')->orderBy('id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    public function jurors(): HasMany
    {
        return $this->hasMany(Juror::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    public function prizes(): HasMany
    {
        return $this->hasMany(Prize::class)->orderBy('position')->orderBy('id');
    }

    public function sponsors(): HasMany
    {
        return $this->hasMany(Sponsor::class)->orderBy('position')->orderBy('id');
    }

    /** Fase pelo calendário: draft | soon | entries | waiting | visits | counting | finished. */
    public function phase(): string
    {
        if ($this->status !== 'published') {
            return $this->status;
        }
        $today = Carbon::now((string) config('onibus.botecos.timezone', 'America/Sao_Paulo'))->format('Y-m-d');
        $d = fn (string $k) => $this->{$k}->format('Y-m-d');

        return match (true) {
            $today >= $d('visits_from') && $today <= $d('visits_until') => 'visits',
            $today > $d('visits_until') => 'counting',
            $today >= $d('entries_from') && $today <= $d('entries_until') => 'entries',
            $today < $d('entries_from') => 'soon',
            default => 'waiting',
        };
    }

    public function acceptsEntries(): bool
    {
        $today = Carbon::now((string) config('onibus.botecos.timezone', 'America/Sao_Paulo'))->format('Y-m-d');

        return $this->status === 'published' && $today >= $this->entries_from->format('Y-m-d') && $today <= $this->entries_until->format('Y-m-d');
    }
}
