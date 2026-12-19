<?php

namespace App\Domains\News\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NewsTip extends Model
{
    public const STATUSES = ['new', 'in_progress', 'used', 'discarded'];

    protected $fillable = ['user_id', 'portal', 'title', 'body', 'location', 'municipality_id', 'contact_allowed', 'status', 'news_article_id', 'handled_by'];

    protected function casts(): array
    {
        return ['contact_allowed' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }
}
