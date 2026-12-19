<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;

/** Foto de documento/registro para conferência (disco privado). */
class ProVerificationFile extends Model
{
    protected $fillable = ['pro_profile_id', 'purpose', 'license_id', 'path', 'mime'];
}
