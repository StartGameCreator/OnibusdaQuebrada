<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\AI\Services\NewsroomAssistant;
use App\Domains\Identity\Models\User;
use App\Domains\Meetings\Models\GoogleAccount;
use App\Domains\Meetings\Models\Meeting;
use App\Domains\Meetings\Models\MeetingParticipant;
use App\Domains\Meetings\Models\MeetingTask;
use App\Domains\Meetings\Services\MeetingService;
use App\Domains\News\Services\NewsWorkflow;
use App\Http\Controllers\Controller;
use App\Integrations\Gemini\GoogleOAuth;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Reuniões da redação com Google Meet, integradas ao painel. */
class MeetingController extends Controller
{
    public function __construct(private readonly MeetingService $meetings, private readonly AuditLogger $audit) {}

    private function guard(Request $request): User
    {
        abort_unless(MeetingService::canUse($request->user()), 403);

        return $request->user();
    }

    private function visible(User $u)
    {
        return Meeting::query()->when(! NewsWorkflow::canPublish($u), fn ($q) => $q->where(fn ($w) => $w
            ->where('organizer_id', $u->id)->orWhereHas('participants', fn ($p) => $p->where('user_id', $u->id))));
    }

    private function card(Meeting $m, User $u): array
    {
        $me = $m->relationLoaded('participants') ? $m->participants->firstWhere('user_id', $u->id) : null;

        return [
            ...$m->only(['id', 'title', 'status', 'is_instant']),
            'starts_at' => $m->starts_at->toIso8601ZuluString(),
            'ends_at' => $m->ends_at->toIso8601ZuluString(),
            'phase' => $m->phase(),
            'organizer' => $m->organizer?->only(['id', 'name']),
            'is_organizer' => $m->organizer_id === $u->id,
            'my_response' => $me?->response,
            'participants_count' => $m->relationLoaded('participants') ? $m->participants->count() : null,
            'has_meet' => (bool) $m->meet_url,
        ];
    }

    /** GET /api/v1/admin/meetings?scope=upcoming|past */
    public function index(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $past = $request->input('scope') === 'past';
        $rows = $this->visible($u)->with(['organizer:id,name', 'participants'])
            ->when($past, fn ($q) => $q->where('ends_at', '<', now())->orderByDesc('starts_at'), fn ($q) => $q->where('ends_at', '>=', now())->orderBy('starts_at'))
            ->limit(100)->get();

        return response()->json(['data' => $rows->map(fn (Meeting $m) => $this->card($m, $u))]);
    }

    /** GET /api/v1/admin/meetings/soon — para o aviso global "reunião começando" no painel */
    public function soon(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $rows = $this->visible($u)->where('status', 'scheduled')
            ->where('starts_at', '<=', now()->addMinutes(15))->where('ends_at', '>=', now())
            ->where(fn ($q) => $q->where('organizer_id', $u->id)->orWhereHas('participants', fn ($p) => $p->where('user_id', $u->id)->where('response', '!=', 'no')))
            ->with(['organizer:id,name', 'participants'])->orderBy('starts_at')->limit(3)->get();

        return response()->json(['data' => $rows->map(fn (Meeting $m) => $this->card($m, $u))]);
    }

    /** GET /api/v1/admin/meetings/people — pessoas da redação que podem ser convidadas */
    public function people(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $rows = User::whereHas('roles', fn ($q) => $q->whereIn('slug', ['news_editor', 'news_reporter', 'super_admin']))
            ->where('id', '!=', $u->id)->orderBy('name')->limit(300)->get(['id', 'name']);

        return response()->json(['data' => $rows]);
    }

    // ── Conta Google (Agenda) ──────────────────────────────────────────────

    public function google(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $acc = GoogleAccount::where('user_id', $u->id)->first();

        return response()->json(['data' => ['connected' => (bool) $acc, 'email' => $acc?->email, 'available' => (bool) config('services.google.client_id')]]);
    }

    public function connectGoogle(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        abort_unless(config('services.google.client_id'), 503, 'Login Google não configurado neste ambiente.');
        $state = Str::random(48);
        Cache::put('ai_oauth:'.$state, ['user' => $u->id, 'purpose' => 'meet'], 600);

        return response()->json(['data' => ['url' => app(GoogleOAuth::class)->authUrl($state, $u->email, config('services.google_meet.scopes'))]]);
    }

    public function disconnectGoogle(Request $request): Response
    {
        $u = $this->guard($request);
        if ($acc = GoogleAccount::where('user_id', $u->id)->first()) {
            app(GoogleOAuth::class)->revoke($acc);
            $acc->delete();
            $this->audit->log('google.account.disconnected', null, ['purpose' => 'meet']);
        }

        return response()->noContent();
    }

    // ── Reuniões ───────────────────────────────────────────────────────────

    private function rules(bool $creating): array
    {
        return [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'min:3', 'max:160'],
            'agenda' => ['nullable', 'string', 'max:5000'],
            'instant' => ['sometimes', 'boolean'],
            'starts_at' => [$creating ? 'required_unless:instant,true' : 'sometimes', 'nullable', 'date'],
            'duration_min' => [$creating ? 'required' : 'sometimes', 'integer', 'between:15,480'],
            'participant_ids' => ['nullable', 'array', 'max:60'],
            'participant_ids.*' => ['integer'],
            'news_article_id' => ['nullable', 'integer', 'exists:news_articles,id'],
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $u = $this->guard($request);
        $m = $this->meetings->create($u, $request->validate($this->rules(true)));

        return response()->json(['data' => $this->detail($m, $u)], 201);
    }

    public function show(Request $request, Meeting $meeting): JsonResponse
    {
        $u = $this->guard($request);
        $this->meetings->assertCanSee($u, $meeting);

        return response()->json(['data' => $this->detail($meeting, $u)]);
    }

    public function update(Request $request, Meeting $meeting): JsonResponse
    {
        $u = $this->guard($request);
        $m = $this->meetings->update($u, $meeting, $request->validate($this->rules(false)));

        return response()->json(['data' => $this->detail($m, $u)]);
    }

    public function cancel(Request $request, Meeting $meeting): JsonResponse
    {
        $u = $this->guard($request);

        return response()->json(['data' => $this->detail($this->meetings->cancel($u, $meeting), $u)]);
    }

    public function respond(Request $request, Meeting $meeting): JsonResponse
    {
        $u = $this->guard($request);
        $this->meetings->respond($u, $meeting, $request->validate(['response' => ['required', Rule::in(['yes', 'no', 'maybe'])]])['response']);

        return response()->json(['data' => $this->detail($meeting, $u)]);
    }

    /** POST .../join — devolve o link do Meet (e registra a entrada) */
    public function join(Request $request, Meeting $meeting): JsonResponse
    {
        $u = $this->guard($request);

        return response()->json(['data' => ['meet_url' => $this->meetings->join($u, $meeting)]]);
    }

    /** PUT .../notes {notes, version} */
    public function notes(Request $request, Meeting $meeting): JsonResponse
    {
        $u = $this->guard($request);
        $d = $request->validate(['notes' => ['present', 'nullable', 'string', 'max:60000'], 'version' => ['required', 'integer', 'min:0']]);
        $m = $this->meetings->saveNotes($u, $meeting, (string) ($d['notes'] ?? ''), $d['version']);

        return response()->json(['data' => ['notes_version' => $m->notes_version, 'notes_updated_at' => $m->updated_at?->toIso8601ZuluString()]]);
    }

    /** POST .../summary — resumo, decisões e tarefas sugeridas pelo Gemini a partir da ata */
    public function summary(Request $request, Meeting $meeting, NewsroomAssistant $ai): JsonResponse
    {
        $u = $this->guard($request);
        $this->meetings->assertCanSee($u, $meeting);
        abort_if(mb_strlen(trim((string) $meeting->notes)) < 40, 422, 'Escreva a ata antes de pedir o resumo.');
        $out = $ai->meetingSummary($u, $meeting->title, $meeting->agenda, (string) $meeting->notes);
        $meeting->update(['summary' => $out['summary']."\n\n".collect($out['decisions'])->map(fn ($d) => '- '.$d)->implode("\n")]);

        return response()->json(['data' => $out]);
    }

    // ── Tarefas ────────────────────────────────────────────────────────────

    public function storeTask(Request $request, Meeting $meeting): JsonResponse
    {
        $u = $this->guard($request);
        $this->meetings->assertCanSee($u, $meeting);
        $d = $request->validate(['text' => ['required', 'string', 'max:300'], 'assignee_id' => ['nullable', 'integer', 'exists:users,id'], 'due_on' => ['nullable', 'date']]);
        $t = $meeting->tasks()->create([...$d, 'text' => trim(strip_tags($d['text'])), 'created_by' => $u->id]);

        return response()->json(['data' => $this->task($t->load('assignee:id,name'))], 201);
    }

    public function updateTask(Request $request, MeetingTask $task): JsonResponse
    {
        $u = $this->guard($request);
        $this->meetings->assertCanSee($u, Meeting::findOrFail($task->meeting_id));
        $d = $request->validate(['text' => ['sometimes', 'string', 'max:300'], 'assignee_id' => ['nullable', 'integer', 'exists:users,id'], 'due_on' => ['nullable', 'date'], 'done' => ['sometimes', 'boolean']]);
        $task->update($d);

        return response()->json(['data' => $this->task($task->load('assignee:id,name'))]);
    }

    public function destroyTask(Request $request, MeetingTask $task): Response
    {
        $u = $this->guard($request);
        $this->meetings->assertCanSee($u, Meeting::findOrFail($task->meeting_id));
        $task->delete();

        return response()->noContent();
    }

    private function task(MeetingTask $t): array
    {
        return [...$t->only(['id', 'text', 'done']), 'due_on' => $t->due_on?->toDateString(), 'assignee' => $t->assignee?->only(['id', 'name'])];
    }

    private function detail(Meeting $m, User $u): array
    {
        $m->load(['organizer:id,name', 'participants.user:id,name', 'tasks.assignee:id,name', 'article:id,slug,title']);

        return [
            ...$this->card($m, $u),
            'agenda' => $m->agenda,
            'meet_url' => $m->status === 'canceled' ? null : $m->meet_url,
            'meet_code' => $m->meet_code,
            'google_event_link' => $m->organizer_id === $u->id ? $m->google_event_link : null,
            'article' => $m->article?->only(['id', 'slug', 'title']),
            'participants' => $m->participants->map(fn (MeetingParticipant $p) => [
                'user' => $p->user?->only(['id', 'name']), 'response' => $p->response, 'joined' => $p->joined_at !== null,
            ]),
            'notes' => $m->notes,
            'notes_version' => $m->notes_version,
            'notes_updated_at' => $m->updated_at?->toIso8601ZuluString(),
            'summary' => $m->summary,
            'tasks' => $m->tasks->map(fn (MeetingTask $t) => $this->task($t)),
            'can_edit' => $m->organizer_id === $u->id && $m->status !== 'canceled',
        ];
    }
}
