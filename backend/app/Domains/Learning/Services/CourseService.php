<?php

namespace App\Domains\Learning\Services;

use App\Domains\Learning\Models\Course;
use App\Domains\Learning\Models\CourseLesson;
use App\Domains\Pros\Models\ProCategory;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cursos da Quebrada (ADR-053). */
class CourseService
{
    private function areas(): Collection
    {
        return cache()->remember('courses:areas', 3600, fn () => ProCategory::whereNull('parent_id')->pluck('name', 'slug'));
    }

    /** Capa: miniatura do primeiro vídeo do YouTube; sem YouTube, null (o site desenha uma capa). */
    private function thumb(Course $c): ?string
    {
        $lessons = $c->relationLoaded('lessons') ? $c->lessons : $c->lessons()->get();
        foreach ($lessons as $l) {
            if ($l->provider && $l->ref && ($t = CourseVideo::toArray($l->provider, $l->ref)['thumbnail_url'])) {
                return $t;
            }
        }

        return null;
    }

    public function card(Course $c, ?array $progress = null): array
    {
        $lessons = $c->relationLoaded('lessons') ? $c->lessons : $c->lessons()->get();
        $done = $progress[$c->id] ?? 0;

        return [
            'id' => $c->id, 'slug' => $c->slug, 'title' => $c->title, 'subtitle' => $c->subtitle,
            'area_slug' => $c->area_slug, 'area' => $c->area_slug ? ($this->areas()[$c->area_slug] ?? null) : null,
            'level' => $c->level, 'level_label' => Course::LEVELS[$c->level] ?? $c->level, 'instructor' => $c->instructor, 'featured' => $c->featured,
            'lessons_count' => $lessons->count(), 'minutes' => (int) $lessons->sum('duration_minutes'),
            'providers' => $lessons->pluck('provider')->filter()->map(fn ($p) => CourseVideo::PROVIDERS[$p][0] ?? $p)->map(fn ($n) => str_starts_with($n, 'YouTube') || str_starts_with($n, 'Playlist') ? 'YouTube' : $n)->unique()->values(),
            'text_lessons' => $lessons->filter(fn ($l) => ! $l->provider)->count(),
            'thumbnail_url' => $this->thumb($c), 'published_at' => $c->published_at?->toIso8601String(), 'views' => $c->views,
            'url_path' => "/curso/{$c->slug}",
            'my_done' => $progress !== null ? $done : null,
            'my_percent' => $progress !== null && $lessons->count() ? (int) round(100 * $done / $lessons->count()) : null,
        ];
    }

    /** Aulas concluídas por curso para um usuário: [course_id => qtde]. */
    public function progressMap(?int $userId, array $courseIds): ?array
    {
        if (! $userId) {
            return null;
        }

        return DB::table('course_progress')->where('user_id', $userId)->whereIn('course_id', $courseIds)
            ->selectRaw('course_id, COUNT(*) AS n')->groupBy('course_id')->pluck('n', 'course_id')->map(fn ($n) => (int) $n)->all();
    }

    public function save(array $d, int $userId, ?Course $c = null): Course
    {
        $data = [
            'title' => trim($d['title']), 'subtitle' => $d['subtitle'] ?? null, 'description' => $d['description'] ?? null,
            'area_slug' => $d['area_slug'] ?? null, 'level' => $d['level'] ?? 'beginner', 'instructor' => $d['instructor'] ?? null,
            'featured' => (bool) ($d['featured'] ?? false), 'sort' => (int) ($d['sort'] ?? 0), 'updated_by' => $userId,
        ];
        if (! $c) {
            $base = Str::slug(Str::limit($data['title'], 100, '')) ?: 'curso';
            if (in_array($base, ['meus', 'og'], true)) {
                $base .= '-curso';
            }
            $slug = $base;
            for ($i = 2; Course::where('slug', $slug)->exists(); $i++) {
                $slug = "{$base}-{$i}";
            }

            return Course::create($data + ['slug' => $slug, 'status' => 'draft', 'created_by' => $userId]);
        }
        $c->update($data);

        return $c->refresh();
    }

    public function setStatus(Course $c, string $status): Course
    {
        if ($status === 'published' && ! $c->lessons()->exists()) {
            throw new TrackingException('no_lessons', 'Coloque pelo menos uma aula antes de publicar.', 422);
        }
        $c->update(['status' => $status, 'published_at' => $status === 'published' ? ($c->published_at ?? now()) : $c->published_at]);

        return $c->refresh();
    }

    public function saveLesson(Course $c, array $d, ?CourseLesson $l = null): CourseLesson
    {
        $video = null;
        if (trim((string) ($d['video'] ?? '')) !== '') {
            $video = CourseVideo::parse($d['video']);
            if (! $video) {
                throw new TrackingException('invalid_video', 'Não reconheci o vídeo. Aceitamos YouTube (vídeo, Shorts, playlist), Facebook, Instagram, TikTok, Vimeo, Dailymotion e Google Drive: cole o link completo ou o código de incorporar. Links curtos (fb.watch, vm.tiktok.com) não servem: abra o vídeo e copie o endereço completo.', 422);
            }
        }
        $content = trim((string) ($d['content'] ?? ''));
        if (! $video && mb_strlen($content) < 20) {
            throw new TrackingException('empty_lesson', 'A aula precisa de um vídeo ou de um texto (pelo menos algumas linhas).', 422);
        }
        $data = [
            'module' => $d['module'] ?? null, 'title' => trim($d['title']), 'description' => $d['description'] ?? null, 'content' => $content !== '' ? $content : null,
            'provider' => $video['provider'] ?? null, 'ref' => $video['ref'] ?? null, 'duration_minutes' => $d['duration_minutes'] ?? null,
        ];
        if ($l) {
            $l->update($data);

            return $l->refresh();
        }
        if ($c->lessons()->count() >= 300) {
            throw new TrackingException('too_many', 'Limite de 300 aulas por curso.', 422);
        }

        return $c->lessons()->create($data + ['position' => (int) $c->lessons()->max('position') + 1]);
    }

    public function reorder(Course $c, array $ids): void
    {
        DB::transaction(function () use ($c, $ids) {
            foreach (array_values($ids) as $i => $id) {
                CourseLesson::where('course_id', $c->id)->whereKey((int) $id)->update(['position' => $i + 1]);
            }
        });
    }

    public function markLesson(int $userId, CourseLesson $l, bool $done): array
    {
        if ($done) {
            DB::table('course_progress')->insertOrIgnore(['user_id' => $userId, 'course_id' => $l->course_id, 'course_lesson_id' => $l->id, 'completed_at' => now()]);
        } else {
            DB::table('course_progress')->where('user_id', $userId)->where('course_lesson_id', $l->id)->delete();
        }
        $total = CourseLesson::where('course_id', $l->course_id)->count();
        $n = DB::table('course_progress')->where('user_id', $userId)->where('course_id', $l->course_id)->count();

        return ['lesson_id' => $l->id, 'done' => $done, 'my_done' => $n, 'my_percent' => $total ? (int) round(100 * $n / $total) : 0, 'completed' => $total > 0 && $n >= $total];
    }
}
