<?php

namespace App\Domains\RadioChat\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RadioChatRoom extends Model
{
    protected $fillable = ['slug', 'name', 'description', 'emoji', 'is_active', 'is_locked', 'slow_mode_seconds', 'sort'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'is_locked' => 'boolean'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function messages(): HasMany
    {
        return $this->hasMany(RadioChatMessage::class);
    }
}
