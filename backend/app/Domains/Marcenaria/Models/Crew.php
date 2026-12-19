<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Equipe de entrega/montagem. */
class Crew extends Model
{
    protected $table = 'mc_crews';

    protected $fillable = ['workshop_id', 'name', 'kind', 'leader_user_id', 'member_ids', 'external_members', 'active'];

    protected function casts(): array
    {
        return ['member_ids' => 'array', 'active' => 'boolean'];
    }
}
