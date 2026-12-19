<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Learning\Models\Course;
use App\Domains\Learning\Models\CourseLesson;
use App\Domains\Learning\Services\CourseService;
use App\Domains\Learning\Services\CourseVideo;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Administração dos Cursos da Quebrada (Superadministrador e Editor do portal). */
class CoursesAdminController extends Controller
{
    public function __construct(private readonly CourseService $courses, private readonly AuditLogger $audit) {}

    private function guard(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::SuperAdmin, RoleSlug::NewsEditor), 403);
    }

    private function rules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:160'], 'subtitle' => ['nullable', 'string', 'max:220'], 'description' => ['nullable', 'string', 'max:8000'],
            'area_slug' => ['nullable', 'string', 'exists:pro_categories,slug'], 'level' => ['nullable', Rule::in(array_keys(Course::LEVELS))],
            'instructor' => ['nullable', 'string', 'max:120'], 'featured' => ['nullable', 'boolean'], 'sort' => ['nullable', 'integer', 'between:-1000,1000'],
        ];
    }

    private function lessonRules(): array
    {
        return [
            'video' => ['nullable', 'string', 'max:3000'], 'content' => ['nullable', 'string', 'max:100000'], 'title' => ['required', 'string', 'min:2', 'max:160'], 'module' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'], 'duration_minutes' => ['nullable', 'integer', 'between:1,1440'],
        ];
    }

    private function full(Course $c): array
    {
        $c->load('lessons');

        return $this->courses->card($c) + ['status' => $c->status, 'description' => $c->description, 'sort' => $c->sort, 'lessons' => $c->lessons->map->full()->values()];
    }

    public function index(Request $r): JsonResponse
    {
        $this->guard($r);
        $list = Course::with('lessons')->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->orderByDesc('updated_at')->limit(300)->get();

        return response()->json(['data' => $list->map(fn ($c) => $this->courses->card($c) + ['status' => $c->status])->values(), 'meta' => ['levels' => Course::LEVELS]]);
    }

    public function show(Request $r, Course $course): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => $this->full($course)]);
    }

    public function store(Request $r): JsonResponse
    {
        $this->guard($r);
        $c = $this->courses->save($r->validate($this->rules()), $r->user()->id);
        $this->audit->log('courses.created', $c, [], $r->user()->id);

        return response()->json(['data' => $this->full($c)], 201);
    }

    public function update(Request $r, Course $course): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => $this->full($this->courses->save($r->validate($this->rules()), $r->user()->id, $course))]);
    }

    /** POST /admin/cursos/{course}/status {status: draft|published|archived} */
    public function status(Request $r, Course $course): JsonResponse
    {
        $this->guard($r);
        $s = $r->validate(['status' => ['required', Rule::in(['draft', 'published', 'archived'])]])['status'];
        $c = $this->courses->setStatus($course, $s);
        $this->audit->log("courses.{$s}", $c, [], $r->user()->id);

        return response()->json(['data' => $this->full($c)]);
    }

    public function destroy(Request $r, Course $course): Response
    {
        $this->guard($r);
        $this->audit->log('courses.deleted', $course, ['title' => $course->title], $r->user()->id);
        $course->delete();

        return response()->noContent();
    }

    /** POST /admin/cursos/video-preview {video} — confere o link antes de salvar a aula. */
    public function preview(Request $r): JsonResponse
    {
        $this->guard($r);
        $v = CourseVideo::parse($r->validate(['video' => ['required', 'string', 'max:3000']])['video']);
        abort_unless($v, 422, 'Não reconheci o vídeo. Aceitamos YouTube, Facebook, Instagram, TikTok, Vimeo, Dailymotion e Google Drive (link completo ou código de incorporar).');

        return response()->json(['data' => CourseVideo::toArray($v['provider'], $v['ref'])]);
    }

    /** POST /admin/cursos/content-preview {content} — vídeos citados no texto, para a prévia do editor. */
    public function contentPreview(Request $r): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => ['embeds' => (object) CourseVideo::embedsIn($r->validate(['content' => ['nullable', 'string', 'max:100000']])['content'] ?? '')], 'meta' => ['providers' => collect(CourseVideo::PROVIDERS)->map(fn ($p) => $p[0])]]);
    }

    public function lessonStore(Request $r, Course $course): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => $this->courses->saveLesson($course, $r->validate($this->lessonRules()))->card()], 201);
    }

    public function lessonUpdate(Request $r, CourseLesson $lesson): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => $this->courses->saveLesson($lesson->course, $r->validate($this->lessonRules()), $lesson)->card()]);
    }

    public function lessonDestroy(Request $r, CourseLesson $lesson): Response
    {
        $this->guard($r);
        $lesson->delete();

        return response()->noContent();
    }

    /** POST /admin/cursos/{course}/aulas/ordem {ids: []} */
    public function reorder(Request $r, Course $course): JsonResponse
    {
        $this->guard($r);
        $this->courses->reorder($course, $r->validate(['ids' => ['required', 'array', 'max:300'], 'ids.*' => ['integer']])['ids']);

        return response()->json(['data' => $this->full($course)]);
    }
}
