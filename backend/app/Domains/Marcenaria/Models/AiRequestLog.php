<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class AiRequestLog extends Model
{
    protected $table = 'mc_ai_requests';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'workshop_id', 'project_id', 'purpose', 'provider', 'model', 'input_tokens', 'output_tokens', 'cost_micros', 'status', 'error'];
}
