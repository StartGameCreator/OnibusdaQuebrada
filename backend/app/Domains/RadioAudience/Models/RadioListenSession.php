<?php

namespace App\Domains\RadioAudience\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Uma audição (do "play" ao "pause"). Anônima: sem usuário, IP ou coordenada exata. */
class RadioListenSession extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = [
        'id', 'source', 'platform', 'device', 'via', 'campaign', 'logged_in', 'geo_consent', 'geo_cell',
        'municipality_id', 'administrative_region_id', 'radio_program_id', 'was_live',
        'started_at', 'last_seen_at', 'ended_at', 'listened_seconds',
    ];

    protected function casts(): array
    {
        return [
            'logged_in' => 'boolean',
            'geo_consent' => 'boolean',
            'was_live' => 'boolean',
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'ended_at' => 'datetime',
            'listened_seconds' => 'integer',
        ];
    }
}
