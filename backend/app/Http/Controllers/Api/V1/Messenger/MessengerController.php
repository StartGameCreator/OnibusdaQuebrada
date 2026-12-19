<?php

namespace App\Http\Controllers\Api\V1\Messenger;

use App\Domains\Messenger\Models\MessengerMessage;
use App\Domains\Messenger\Models\MessengerReport;
use App\Domains\Messenger\Services\MessengerService;
use App\Domains\Messenger\Services\PresenceService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Messenger da Daquebrada (todas as rotas exigem login). */
class MessengerController extends Controller
{
    public function __construct(private readonly MessengerService $m, private readonly PresenceService $presence) {}

    // Perfil e presença

    public function me(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->m->me($r->user()), 'meta' => ['min_age' => (int) config('onibus.messenger.min_age')]]);
    }

    public function setup(Request $r): JsonResponse
    {
        $d = $r->validate([
            'age' => ['nullable', Rule::in(['adult', 'teen', 'under'])],
            'accept_terms' => ['nullable', 'boolean'],
            'display_name' => ['nullable', 'string', 'min:2', 'max:60'],
            'headline' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:60'],
            'status_text' => ['nullable', 'string', 'max:80'],
            'show_photo' => ['nullable', 'boolean'],
            'discoverable' => ['nullable', 'boolean'],
            'show_online' => ['nullable', 'boolean'],
            'show_app' => ['nullable', 'boolean'],
            'show_listening' => ['nullable', 'boolean'],
        ]);
        $this->m->setup($r->user(), $d);

        return response()->json(['data' => $this->m->me($r->user())]);
    }

    public function presence(Request $r): Response
    {
        $d = $r->validate(['app' => ['required', Rule::in(array_keys(PresenceService::APPS))], 'listening' => ['nullable', 'boolean']]);
        if ($this->m->profile($r->user())?->banned_at === null && $this->m->profile($r->user())) {
            $this->presence->beat($r->user()->id, $d['app'], (bool) ($d['listening'] ?? false));
        }

        return response()->noContent();
    }

    public function offline(Request $r): Response
    {
        $this->presence->offline($r->user()->id);

        return response()->noContent();
    }

    public function summary(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->m->summary($r->user())]);
    }

    // Pessoas e conexões

    public function search(Request $r): JsonResponse
    {
        $q = (string) $r->validate(['q' => ['required', 'string', 'max:60']])['q'];

        return response()->json(['data' => $this->m->search($r->user(), $q)]);
    }

    public function person(Request $r, int $userId): JsonResponse
    {
        return response()->json(['data' => $this->m->person($r->user(), $userId)]);
    }

    public function connections(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->m->connections($r->user())]);
    }

    public function invitations(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->m->invitations($r->user())]);
    }

    public function invite(Request $r): JsonResponse
    {
        $d = $r->validate(['user_id' => ['required', 'integer']]);
        $c = $this->m->invite($r->user(), (int) $d['user_id']);

        return response()->json(['data' => ['id' => $c->id, 'status' => $c->status]], 201);
    }

    public function respond(Request $r, int $connection): JsonResponse
    {
        $d = $r->validate(['accept' => ['required', 'boolean']]);
        $c = $this->m->respond($r->user(), $connection, (bool) $d['accept']);

        return response()->json(['data' => ['id' => $c->id, 'status' => $c->status]]);
    }

    public function withdraw(Request $r, int $connection): Response
    {
        $this->m->withdraw($r->user(), $connection);

        return response()->noContent();
    }

    public function disconnect(Request $r, int $userId): Response
    {
        $this->m->disconnect($r->user(), $userId);

        return response()->noContent();
    }

    public function blocked(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->m->blocked($r->user())]);
    }

    public function block(Request $r, int $userId): Response
    {
        $this->m->block($r->user(), $userId);

        return response()->noContent();
    }

    public function unblock(Request $r, int $userId): Response
    {
        $this->m->unblock($r->user(), $userId);

        return response()->noContent();
    }

    // Conversas

    public function conversations(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->m->conversations($r->user(), $r->boolean('archived'))]);
    }

    public function open(Request $r): JsonResponse
    {
        $d = $r->validate(['user_id' => ['required', 'integer']]);

        return response()->json(['data' => ['id' => $this->m->openWith($r->user(), (int) $d['user_id'])->id]]);
    }

    public function messages(Request $r, int $conversation): JsonResponse
    {
        $d = $r->validate(['before' => ['nullable', 'integer'], 'limit' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $c = $this->m->conversation($r->user(), $conversation);
        $other = $c->otherId($r->user()->id);

        return response()->json([
            'data' => $this->m->messages($r->user(), $c, $d['before'] ?? null, (int) ($d['limit'] ?? 40)),
            'meta' => ['other_read_id' => $this->m->otherRead($r->user(), $c), 'person' => rescue(fn () => $this->m->person($r->user(), $other), null, false), 'has_teen' => $c->has_teen],
        ]);
    }

    public function send(Request $r, int $conversation): JsonResponse
    {
        $d = $r->validate(['body' => ['required', 'string', 'max:'.config('onibus.messenger.max_length')]]);
        $msg = $this->m->send($r->user(), $this->m->conversation($r->user(), $conversation), $d['body']);

        return response()->json(['data' => $msg->toApiArray()], 201);
    }

    public function edit(Request $r, int $message): JsonResponse
    {
        $d = $r->validate(['body' => ['required', 'string', 'max:'.config('onibus.messenger.max_length')]]);

        return response()->json(['data' => $this->m->edit($r->user(), MessengerMessage::findOrFail($message), $d['body'])->toApiArray()]);
    }

    public function destroy(Request $r, int $message): Response
    {
        $this->m->delete($r->user(), MessengerMessage::findOrFail($message));

        return response()->noContent();
    }

    public function read(Request $r, int $conversation): Response
    {
        $d = $r->validate(['message_id' => ['required', 'integer']]);
        $this->m->read($r->user(), $this->m->conversation($r->user(), $conversation), (int) $d['message_id']);

        return response()->noContent();
    }

    public function typing(Request $r, int $conversation): Response
    {
        $this->m->typing($r->user(), $this->m->conversation($r->user(), $conversation));

        return response()->noContent();
    }

    public function state(Request $r, int $conversation): Response
    {
        $d = $r->validate(['archived' => ['nullable', 'boolean'], 'muted' => ['nullable', 'boolean'], 'clear' => ['nullable', 'boolean']]);
        $this->m->updateState($r->user(), $this->m->conversation($r->user(), $conversation), $d);

        return response()->noContent();
    }

    public function report(Request $r, int $conversation): JsonResponse
    {
        $d = $r->validate([
            'message_id' => ['nullable', 'integer'],
            'reason' => ['required', Rule::in(MessengerReport::REASONS)],
            'details' => ['nullable', 'string', 'max:1000'],
            'block' => ['nullable', 'boolean'],
        ]);
        $rep = $this->m->report($r->user(), $this->m->conversation($r->user(), $conversation), $d['message_id'] ?? null, $d['reason'], $d['details'] ?? null, (bool) ($d['block'] ?? false));

        return response()->json(['data' => ['id' => $rep->id]], 201);
    }
}
