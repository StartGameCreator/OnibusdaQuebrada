<?php

namespace App\Domains\Events\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EvComment extends Model
{
    protected $table = 'ev_comments';

    protected $fillable = ['ev_coverage_id', 'user_id', 'body', 'status', 'reports'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coverage(): BelongsTo
    {
        return $this->belongsTo(EvCoverage::class, 'ev_coverage_id');
    }
}
