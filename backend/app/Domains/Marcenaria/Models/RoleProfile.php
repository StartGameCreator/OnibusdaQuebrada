<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Perfil de acesso criado pela marcenaria (ADR-073): substitui as permissões do papel do membro. */
class RoleProfile extends Model
{
    protected $table = 'mc_role_profiles';

    protected $fillable = ['workshop_id', 'name', 'description', 'permissions'];

    protected function casts(): array
    {
        return ['permissions' => 'array'];
    }
}
