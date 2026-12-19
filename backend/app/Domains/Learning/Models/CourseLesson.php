<?php

namespace App\Domains\Learning\Models;

use App\Domains\Learning\Services\CourseVideo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseLesson extends Model
{
    protected $fillable = ['course_id', 'module', 'title', 'description', 'content', 'provider', 'ref', 'duration_minutes', 'position'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function card(): array
    {
        return [
            'id' => $this->id, 'module' => $this->module, 'title' => $this->title, 'description' => $this->description,
            'duration_minutes' => $this->duration_minutes, 'position' => $this->position,
            'video' => $this->provider && $this->ref ? CourseVideo::toArray($this->provider, $this->ref) : null,
        ];
    }

    /** Aula completa: card + texto da aula e os vídeos citados no texto (já convertidos em player). */
    public function full(): array
    {
        $words = str_word_count(strip_tags((string) $this->content));

        return $this->card() + ['content' => $this->content, 'embeds' => (object) CourseVideo::embedsIn($this->content), 'reading_minutes' => $words ? max(1, (int) round($words / 200)) : 0];
    }
}
