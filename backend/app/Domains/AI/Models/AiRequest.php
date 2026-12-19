<?php

namespace App\Domains\AI\Models;

use Illuminate\Database\Eloquent\Model;

class AiRequest extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'news_article_id', 'action', 'model', 'mode', 'grounded', 'prompt_tokens', 'output_tokens', 'status', 'error'];

    protected function casts(): array
    {
        return ['grounded' => 'boolean', 'created_at' => 'datetime'];
    }
}
