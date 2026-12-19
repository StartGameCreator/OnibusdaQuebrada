<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class ProfessionalProfile extends Model
{
    protected $table = 'mc_professional_profiles';

    protected $fillable = ['user_id', 'roles', 'headline', 'bio', 'municipality_id', 'available'];

    protected function casts(): array
    {
        return ['roles' => 'array', 'available' => 'boolean'];
    }
}
