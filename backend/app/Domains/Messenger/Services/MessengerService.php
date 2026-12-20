<?php

namespace App\Domains\Messenger\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Communication\Models\UserBlock;
use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Messenger\Models\MessengerConnection;
use App\Domains\Messenger\Models\MessengerConversation;
use App\Domains\Messenger\Models\MessengerConversationState;
use App\Domains\Messenger\Models\MessengerMessage;
use App\Domains\Messenger\Models\MessengerProfile;
use App\Domains\Messenger\Models\MessengerReport;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Messenger da Daquebrada — regras:
 * - só conversa quem é conexão aceita (convite → aceite), como no LinkedIn;
 * - idade mínima declarada (16); 16–17 anos ("teen") não aparecem na busca, não recebem
 *   convite de adultos e têm links/contatos bloqueados nas conversas;
 * - bloqueio vale no ecossistema todo (user_blocks) e desfaz a conexão;
 * - denúncia leva à moderação só o trecho denunciado (não há leitura geral de conversas);
 * - mensagens criptografadas no banco; apagar esconde para os dois e o texto é eliminado
 *   depois de 30 dias (prazo para denúncia).
 */
class MessengerService
{
    public function __construct(private readonly PresenceService $presence, private readonly AuditLogger $audit) {}

    private function fail(string $code, string $message, int $status = 422): never
    {
        throw new TrackingException($code, $message, $status);
    }

    // ── Perfil ─────────────────────────────────────────────────────────────

    public function profile(User $u): ?MessengerProfile
    {
        return MessengerProfile::find($u->id);
    }

    /** Perfil exigido para usar o Messenger (e não banido). */
    public function active(User $u): MessengerProfile
    {
        $p = $this->profile($u);
        if (! $p) {
            $this->fail('messenger_setup_required', 'Ative seu perfil no Messenger primeiro.', 409);
        }
        if ($p->banned_at) {
            $this->fail('messenger_banned', 'Seu acesso ao Messenger foi suspenso pela moderação.', 403);
        }

        return $p;
    }

    /** Ativa ou atualiza o perfil. $age: adult | teen | under */
    public function setup(User $u, array $d): MessengerProfile
    {
        if (($d['age'] ?? null) === 'under') {
            $this->fail('messenger_age', 'O Messenger é para quem tem '.config('onibus.messenger.min_age').' anos ou mais.', 403);
        }
        $p = $this->profile($u);
        $band = $d['age'] ?? $p?->age_band;
        if (! in_array($band, ['adult', 'teen'], true)) {
            $this->fail('messenger_age', 'Informe sua faixa de idade.');
        }
        $teen = $band === 'teen';
        $text = fn (?string $v, int $max) => $v === null ? null : (trim(Str::limit(strip_tags($v), $max, '')) ?: null);
        foreach (['headline', 'status_text'] as $f) {
            if ($teen && isset($d[$f])) {
                $this->filter((string) $d[$f]);
            }
        }
        $attrs = array_filter([
            'display_name' => isset($d['display_name']) ? $text($d['display_name'], 60) : null,
            'headline' => array_key_exists('headline', $d) ? ($text($d['headline'], 120) ?? '') : null,
            'city' => array_key_exists('city', $d) ? ($text($d['city'], 60) ?? '') : null,
            'status_text' => array_key_exists('status_text', $d) ? ($text($d['status_text'], 80) ?? '') : null,
        ], fn ($v) => $v !== null);
        $attrs = array_map(fn ($v) => $v === '' ? null : $v, $attrs);
        foreach (['show_photo', 'discoverable', 'show_online', 'show_app', 'show_listening'] as $b) {
            if (array_key_exists($b, $d)) {
                $attrs[$b] = (bool) $d[$b];
            }
        }
        if ($teen) {
            $attrs['discoverable'] = false;          // nunca aparece na busca
        }

        if (! $p) {
            if (empty($d['accept_terms'])) {
                $this->fail('messenger_terms', 'Aceite as regras do Messenger para continuar.');
            }
            $p = MessengerProfile::create([
                'user_id' => $u->id,
                'display_name' => $attrs['display_name'] ?? Str::limit($u->name, 60, ''),
                'age_band' => $band,
                'age_declared_at' => now(),
                'terms_accepted_at' => now(),
                'show_online' => false, 'show_app' => false, 'show_listening' => false,
                'discoverable' => ! $teen,
                ...array_diff_key($attrs, ['display_name' => 1]),
            ]);
        } else {
            if ($band !== $p->age_band) {
                $attrs['age_band'] = $band;
                $attrs['age_declared_at'] = now();
                $attrs['discoverable'] = $band === 'adult' && ($attrs['discoverable'] ?? false);
                $this->audit->log('messenger.age_band_changed', null, ['from' => $p->age_band, 'to' => $band], $u->id);
            }
            $p->update($attrs);
        }
        // Conversas com teen precisam saber disso (filtro de links/contatos)
        MessengerConversation::where('user_a_id', $u->id)->orWhere('user_b_id', $u->id)->get()
            ->each(fn ($c) => $c->update(['has_teen' => MessengerProfile::whereIn('user_id', [$c->user_a_id, $c->user_b_id])->where('age_band', 'teen')->exists()]));

        return $p->refresh();
    }

    public function me(User $u): ?array
    {
        $p = $this->profile($u);
        if (! $p) {
            return null;
        }

        return [
            ...$p->card(),
            'age_band' => $p->age_band,
            'discoverable' => $p->discoverable,
            'show_photo' => $p->show_photo,
            'show_online' => $p->show_online,
            'show_app' => $p->show_app,
            'show_listening' => $p->show_listening,
            'status_text' => $p->status_text,
            'banned' => (bool) $p->banned_at,
        ];
    }

    // ── Pessoas e conexões ─────────────────────────────────────────────────

    public function search(User $u, string $q): Collection
    {
        $this->active($u);
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return collect();
        }
        $blocked = $this->blockedIds($u->id);
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        return MessengerProfile::with('user:id,avatar_url')
            ->where('discoverable', true)->where('age_band', 'adult')->whereNull('banned_at')
            ->where('user_id', '!=', $u->id)->whereNotIn('user_id', $blocked)
            ->where(fn ($w) => $w->whereLikeText('display_name', $like)->orWhereLikeText('headline', $like))
            ->orderBy('display_name')->limit(20)->get()
            ->map(fn ($p) => [...$p->card(), 'connection' => $this->connectionState($u->id, $p->user_id)]);
    }

    /** Perfil de outra pessoa como $u vê (presença só se forem conexões). */
    public function person(User $u, int $otherId): array
    {
        $this->active($u);
        $p = MessengerProfile::with('user:id,avatar_url')->find($otherId);
        if (! $p || $p->banned_at || UserBlock::between($u->id, $otherId)) {
            $this->fail('not_found', 'Pessoa não encontrada.', 404);
        }
        $state = $this->connectionState($u->id, $otherId);
        // Teen só é visível para quem já tem vínculo (conexão ou convite) com ele
        if ($p->isTeen() && $state['status'] === 'none') {
            $this->fail('not_found', 'Pessoa não encontrada.', 404);
        }

        return [...$p->card(), 'connection' => $state, 'presence' => $state['status'] === 'accepted' ? $this->presence->visibleFor($p) : null];
    }

    public function connectionState(int $me, int $other): array
    {
        $c = MessengerConnection::between($me, $other);
        if (! $c || $c->status === 'declined') {
            return ['status' => 'none', 'id' => null, 'direction' => null];
        }

        return ['status' => $c->status, 'id' => $c->id, 'direction' => $c->status === 'pending' ? ($c->requester_id === $me ? 'sent' : 'received') : null];
    }

    public function invite(User $u, int $toId): MessengerConnection
    {
        $me = $this->active($u);
        if ($toId === $u->id) {
            $this->fail('invalid', 'Você não pode se convidar.');
        }
        $to = MessengerProfile::find($toId);
        // Mesma resposta para "não existe", "bloqueado", "banido" e "adulto convidando teen": não revela nada
        if (! $to || $to->banned_at || UserBlock::between($u->id, $toId) || ($to->isTeen() && ! $me->isTeen())) {
            $this->fail('cannot_invite', 'Não é possível convidar esta pessoa.', 403);
        }
        $existing = MessengerConnection::between($u->id, $toId);
        if ($existing?->status === 'accepted') {
            $this->fail('already_connected', 'Vocês já são conexões.');
        }
        if ($existing?->status === 'pending') {
            if ($existing->addressee_id === $u->id) {
                return $this->respond($u, $existing->id, true);   // a outra pessoa já tinha convidado
            }
            $this->fail('already_invited', 'Convite já enviado. Aguarde a resposta.');
        }
        if ($existing?->status === 'declined' && $existing->responded_at?->gt(now()->subDays(30))) {
            $this->fail('cannot_invite', 'Não é possível convidar esta pessoa agora.', 403);
        }
        $key = "msgr-invite:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.messenger.invites_per_day.'.$me->age_band))) {
            $this->fail('too_many_invites', 'Você atingiu o limite de convites de hoje.', 429);
        }
        RateLimiter::hit($key, 86400);

        $c = MessengerConnection::updateOrCreate(['pair_key' => MessengerConnection::key($u->id, $toId)], [
            'requester_id' => $u->id, 'addressee_id' => $toId, 'status' => 'pending', 'responded_at' => null,
        ]);
        rescue(fn () => event(new MessengerEvent('messenger.invite', ['connection_id' => $c->id, 'from' => $me->card()], [$toId])), report: false);

        return $c;
    }

    public function respond(User $u, int $connectionId, bool $accept): MessengerConnection
    {
        $me = $this->active($u);
        $c = MessengerConnection::where('id', $connectionId)->where('addressee_id', $u->id)->where('status', 'pending')->first();
        if (! $c) {
            $this->fail('not_found', 'Convite não encontrado.', 404);
        }
        $c->update(['status' => $accept ? 'accepted' : 'declined', 'responded_at' => now()]);
        if ($accept) {
            rescue(fn () => event(new MessengerEvent('messenger.connection', ['connection_id' => $c->id, 'with' => $me->card()], [$c->requester_id])), report: false);
        }

        return $c;
    }

    public function withdraw(User $u, int $connectionId): void
    {
        MessengerConnection::where('id', $connectionId)->where('requester_id', $u->id)->where('status', 'pending')->delete()
            ?: $this->fail('not_found', 'Convite não encontrado.', 404);
    }

    public function disconnect(User $u, int $otherId): void
    {
        MessengerConnection::where('pair_key', MessengerConnection::key($u->id, $otherId))->delete();
    }

    public function connections(User $u): Collection
    {
        $this->active($u);
        $rows = MessengerConnection::where('status', 'accepted')
            ->where(fn ($w) => $w->where('requester_id', $u->id)->orWhere('addressee_id', $u->id))->get();
        $profiles = MessengerProfile::with('user:id,avatar_url')->whereIn('user_id', $rows->map->otherId($u->id))->whereNull('banned_at')->get();

        return $profiles->map(fn ($p) => [...$p->card(), 'presence' => $this->presence->visibleFor($p)])
            ->sortBy([fn ($a, $b) => ($b['presence']['online'] ?? false) <=> ($a['presence']['online'] ?? false), fn ($a, $b) => strcmp($a['name'], $b['name'])])
            ->values();
    }

    public function invitations(User $u): array
    {
        $this->active($u);
        $pending = MessengerConnection::where('status', 'pending')->where(fn ($w) => $w->where('requester_id', $u->id)->orWhere('addressee_id', $u->id))->latest()->get();
        $profiles = MessengerProfile::with('user:id,avatar_url')->whereIn('user_id', $pending->map->otherId($u->id))->get()->keyBy('user_id');
        $map = fn ($c) => ['id' => $c->id, 'person' => $profiles[$c->otherId($u->id)]?->card(), 'created_at' => $c->created_at?->toIso8601String()];

        return [
            'received' => $pending->where('addressee_id', $u->id)->filter(fn ($c) => isset($profiles[$c->requester_id]))->map($map)->values(),
            'sent' => $pending->where('requester_id', $u->id)->filter(fn ($c) => isset($profiles[$c->addressee_id]))->map($map)->values(),
        ];
    }

    public function block(User $u, int $otherId): void
    {
        if ($otherId === $u->id) {
            $this->fail('invalid', 'Operação inválida.');
        }
        if (! User::whereKey($otherId)->exists()) {
            $this->fail('not_found', 'Pessoa não encontrada.', 404);
        }
        UserBlock::firstOrCreate(['blocker_id' => $u->id, 'blocked_id' => $otherId]);
        $this->disconnect($u, $otherId);
    }

    public function unblock(User $u, int $otherId): void
    {
        UserBlock::where('blocker_id', $u->id)->where('blocked_id', $otherId)->delete();
    }

    public function blocked(User $u): Collection
    {
        $ids = UserBlock::where('blocker_id', $u->id)->pluck('blocked_id');

        return MessengerProfile::with('user:id,avatar_url')->whereIn('user_id', $ids)->get()->map->card();
    }

    private function blockedIds(int $me): array
    {
        return UserBlock::where('blocker_id', $me)->pluck('blocked_id')
            ->merge(UserBlock::where('blocked_id', $me)->pluck('blocker_id'))->unique()->all();
    }

    // ── Conversas ──────────────────────────────────────────────────────────

    public function openWith(User $u, int $otherId): MessengerConversation
    {
        $this->active($u);
        if (! MessengerConnection::connected($u->id, $otherId) || UserBlock::between($u->id, $otherId)) {
            $this->fail('not_connected', 'Vocês precisam ser conexões para conversar.', 403);
        }
        $teen = MessengerProfile::whereIn('user_id', [$u->id, $otherId])->where('age_band', 'teen')->exists();
        $c = MessengerConversation::firstOrCreate(
            ['pair_key' => MessengerConnection::key($u->id, $otherId)],
            ['user_a_id' => min($u->id, $otherId), 'user_b_id' => max($u->id, $otherId), 'has_teen' => $teen],
        );
        foreach ([$u->id, $otherId] as $id) {
            MessengerConversationState::firstOrCreate(['messenger_conversation_id' => $c->id, 'user_id' => $id]);
        }

        return $c;
    }

    public function conversation(User $u, int $id): MessengerConversation
    {
        $c = MessengerConversation::find($id);
        if (! $c || ! $c->hasUser($u->id)) {
            $this->fail('not_found', 'Conversa não encontrada.', 404);
        }

        return $c;
    }

    private function state(MessengerConversation $c, int $userId): MessengerConversationState
    {
        return MessengerConversationState::firstOrCreate(['messenger_conversation_id' => $c->id, 'user_id' => $userId]);
    }

    public function conversations(User $u, bool $archived = false): Collection
    {
        $this->active($u);
        $states = MessengerConversationState::where('user_id', $u->id)->where('archived', $archived)->get()->keyBy('messenger_conversation_id');
        $convs = MessengerConversation::whereIn('id', $states->keys())->whereNotNull('last_message_id')->orderByDescNullsLast('last_message_at')->limit(100)->get();
        $profiles = MessengerProfile::with('user:id,avatar_url')->whereIn('user_id', $convs->map->otherId($u->id))->get()->keyBy('user_id');
        $last = MessengerMessage::whereIn('id', $convs->pluck('last_message_id'))->get()->keyBy('id');

        return $convs->map(function ($c) use ($u, $states, $profiles, $last) {
            $s = $states[$c->id];
            if ($c->last_message_id <= $s->cleared_before_id) {
                return null;
            }
            $p = $profiles[$c->otherId($u->id)] ?? null;
            $m = $last[$c->last_message_id] ?? null;
            $connected = MessengerConnection::connected($u->id, $c->otherId($u->id));

            return [
                'id' => $c->id,
                'person' => $p?->card() ?? ['user_id' => $c->otherId($u->id), 'name' => 'Conta removida', 'headline' => null, 'city' => null, 'photo_url' => null],
                'presence' => $p && $connected && ! $p->banned_at ? $this->presence->visibleFor($p) : null,
                'can_send' => $connected && $p && ! $p->banned_at && ! UserBlock::between($u->id, $c->otherId($u->id)),
                'last_message' => $m ? ['from_me' => $m->sender_id === $u->id, 'text' => $m->deleted_at ? null : Str::limit($m->body, 90), 'deleted' => (bool) $m->deleted_at, 'at' => $m->created_at?->toIso8601String()] : null,
                'unread' => MessengerMessage::where('messenger_conversation_id', $c->id)->where('id', '>', max($s->last_read_message_id, $s->cleared_before_id))->where('sender_id', '!=', $u->id)->whereNull('deleted_at')->count(),
                'muted' => (bool) $s->muted_until?->isFuture(),
                'archived' => $s->archived,
            ];
        })->filter()->values();
    }

    public function summary(User $u): array
    {
        if (! $this->profile($u)) {
            return ['active' => false, 'unread' => 0, 'invitations' => 0];
        }
        $states = MessengerConversationState::where('user_id', $u->id)->where('archived', false)->get();
        $unread = 0;
        foreach ($states as $s) {
            $unread += MessengerMessage::where('messenger_conversation_id', $s->messenger_conversation_id)->where('id', '>', max($s->last_read_message_id, $s->cleared_before_id))
                ->where('sender_id', '!=', $u->id)->whereNull('deleted_at')->exists() ? 1 : 0;
        }

        return ['active' => true, 'unread' => $unread, 'invitations' => MessengerConnection::where('addressee_id', $u->id)->where('status', 'pending')->count()];
    }

    public function messages(User $u, MessengerConversation $c, ?int $before = null, int $limit = 40): Collection
    {
        $this->active($u);
        $s = $this->state($c, $u->id);

        return MessengerMessage::where('messenger_conversation_id', $c->id)->where('id', '>', $s->cleared_before_id)
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->orderByDesc('id')->limit(min(100, $limit))->get()->reverse()->values()->map->toApiArray();
    }

    public function send(User $u, MessengerConversation $c, string $body): MessengerMessage
    {
        $this->active($u);
        $other = $c->otherId($u->id);
        $op = MessengerProfile::find($other);
        if (! $op || $op->banned_at || ! MessengerConnection::connected($u->id, $other) || UserBlock::between($u->id, $other)) {
            $this->fail('not_connected', 'Não é possível enviar mensagens nesta conversa.', 403);
        }
        $body = trim(str_replace("\0", '', $body));
        if ($body === '' || mb_strlen($body) > (int) config('onibus.messenger.max_length')) {
            $this->fail('invalid_length', 'A mensagem precisa ter entre 1 e '.config('onibus.messenger.max_length').' caracteres.');
        }
        if ($c->has_teen) {
            $this->filter($body);
        }
        $key = "msgr-send:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.messenger.messages_per_minute'))) {
            $this->fail('slow_down', 'Muitas mensagens seguidas. Espere um pouco.', 429);
        }
        RateLimiter::hit($key, 60);

        $m = DB::transaction(function () use ($u, $c, $body) {
            $m = MessengerMessage::create(['messenger_conversation_id' => $c->id, 'sender_id' => $u->id, 'body' => $body]);
            $c->update(['last_message_id' => $m->id, 'last_message_at' => now()]);
            $this->state($c, $u->id)->update(['last_read_message_id' => $m->id, 'archived' => false]);
            $this->state($c, $c->otherId($u->id))->update(['archived' => false]);

            return $m;
        });
        rescue(fn () => event(new MessengerEvent('messenger.message', $m->toApiArray(), [$u->id, $other])), report: false);

        return $m;
    }

    public function edit(User $u, MessengerMessage $m, string $body): MessengerMessage
    {
        if ($m->sender_id !== $u->id || $m->deleted_at) {
            $this->fail('forbidden', 'Você só pode editar suas mensagens.', 403);
        }
        if ($m->created_at->lt(now()->subMinutes((int) config('onibus.messenger.edit_minutes')))) {
            $this->fail('edit_window', 'O prazo para editar esta mensagem acabou.');
        }
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > (int) config('onibus.messenger.max_length')) {
            $this->fail('invalid_length', 'Mensagem inválida.');
        }
        if ($m->conversation->has_teen) {
            $this->filter($body);
        }
        $m->update(['body' => $body, 'edited_at' => now()]);
        $c = $m->conversation;
        rescue(fn () => event(new MessengerEvent('messenger.message.updated', $m->toApiArray(), [$c->user_a_id, $c->user_b_id])), report: false);

        return $m;
    }

    public function delete(User $u, MessengerMessage $m): void
    {
        if ($m->sender_id !== $u->id) {
            $this->fail('forbidden', 'Você só pode apagar suas mensagens.', 403);
        }
        $m->update(['deleted_at' => now()]);   // texto fica guardado 30 dias para denúncias, depois é eliminado
        $c = $m->conversation;
        rescue(fn () => event(new MessengerEvent('messenger.message.updated', $m->toApiArray(), [$c->user_a_id, $c->user_b_id])), report: false);
    }

    public function read(User $u, MessengerConversation $c, int $messageId): void
    {
        $s = $this->state($c, $u->id);
        $messageId = min($messageId, (int) $c->last_message_id);
        if ($messageId > $s->last_read_message_id) {
            $s->update(['last_read_message_id' => $messageId]);
            rescue(fn () => event(new MessengerEvent('messenger.read', ['conversation_id' => $c->id, 'user_id' => $u->id, 'last_read_message_id' => $messageId], [$c->otherId($u->id)])), report: false);
        }
    }

    /** Até onde a outra pessoa leu (para o "visto"). */
    public function otherRead(User $u, MessengerConversation $c): int
    {
        return (int) MessengerConversationState::where('messenger_conversation_id', $c->id)->where('user_id', $c->otherId($u->id))->value('last_read_message_id');
    }

    public function typing(User $u, MessengerConversation $c): void
    {
        if (Cache::add("msgr-typing:{$c->id}:{$u->id}", 1, 3)) {
            rescue(fn () => event(new MessengerEvent('messenger.typing', ['conversation_id' => $c->id, 'user_id' => $u->id], [$c->otherId($u->id)])), report: false);
        }
    }

    public function updateState(User $u, MessengerConversation $c, array $d): void
    {
        $s = $this->state($c, $u->id);
        $attrs = [];
        if (array_key_exists('archived', $d)) {
            $attrs['archived'] = (bool) $d['archived'];
        }
        if (array_key_exists('muted', $d)) {
            $attrs['muted_until'] = $d['muted'] ? now()->addYears(10) : null;
        }
        if (! empty($d['clear'])) {
            $attrs['cleared_before_id'] = (int) $c->last_message_id;
        }
        $s->update($attrs);
    }

    // ── Denúncias e moderação ──────────────────────────────────────────────

    public function report(User $u, MessengerConversation $c, ?int $messageId, string $reason, ?string $details, bool $block): MessengerReport
    {
        $other = $c->otherId($u->id);
        $upTo = $messageId ? MessengerMessage::where('id', $messageId)->where('messenger_conversation_id', $c->id)->value('id') : $c->last_message_id;
        if ($messageId && ! $upTo) {
            $this->fail('not_found', 'Mensagem não encontrada.', 404);
        }
        // Evidência: as últimas 20 mensagens até a denunciada (inclui apagadas ainda guardadas)
        $evidence = MessengerMessage::where('messenger_conversation_id', $c->id)->where('id', '<=', (int) $upTo)
            ->orderByDesc('id')->limit(20)->get()->reverse()->values()
            ->map(fn ($m) => ['id' => $m->id, 'from' => $m->sender_id === $other ? 'reported' : 'reporter', 'body' => $m->body, 'deleted' => (bool) $m->deleted_at, 'at' => $m->created_at?->toIso8601String()])->all();
        $r = MessengerReport::create([
            'reporter_id' => $u->id, 'reported_user_id' => $other, 'messenger_message_id' => $messageId,
            'reason' => $reason, 'details' => $details ? Str::limit($details, 1000, '') : null, 'evidence' => $evidence,
        ]);
        if ($block) {
            $this->block($u, $other);
        }

        return $r;
    }

    public function resolveReport(User $moderator, MessengerReport $r, string $action, ?string $note): MessengerReport
    {
        if ($r->status !== 'open') {
            $this->fail('already_resolved', 'Esta denúncia já foi analisada.');
        }
        if ($action === 'ban') {
            MessengerProfile::where('user_id', $r->reported_user_id)->update(['banned_at' => now(), 'ban_reason' => Str::limit($note ?: 'Violação das regras do Messenger', 255, '')]);
            $this->presence->offline($r->reported_user_id);
        }
        $r->update(['status' => $action === 'dismiss' ? 'dismissed' : 'actioned', 'reviewed_by' => $moderator->id, 'reviewed_at' => now(), 'resolution' => $note ? Str::limit($note, 255, '') : $action]);
        $this->audit->log('messenger.report_resolved', $r, ['action' => $action], $moderator->id);

        return $r;
    }

    public function unban(User $moderator, int $userId): void
    {
        MessengerProfile::where('user_id', $userId)->update(['banned_at' => null, 'ban_reason' => null]);
        $this->audit->log('messenger.unbanned', null, ['user_id' => $userId], $moderator->id);
    }

    /** Elimina o texto de mensagens apagadas há mais de 30 dias. */
    public function purgeDeleted(): int
    {
        return DB::table('messenger_messages')->whereNotNull('deleted_at')->where('deleted_at', '<', now()->subDays(30))
            ->whereNotNull('body')->update(['body' => null]);
    }

    /** Proteções extras quando há alguém de 16–17 anos na conversa (ou no perfil dele). */
    public function filter(string $body): void
    {
        if (preg_match('~(https?://|www\.|\b[\p{L}\p{N}-]+\.(com|net|org|br|io|gg|me|ly|xyz|app|site|link|tv)\b)~iu', $body)) {
            $this->fail('links_blocked', 'Links não são permitidos nesta conversa.');
        }
        if (preg_match('/[\w.+-]+@[\w-]+\.[\w.]+/u', $body) || preg_match('/(\d[\s\-.()]*){8,}/', $body)) {
            $this->fail('contact_blocked', 'Para segurança, não compartilhe telefone, e-mail ou documentos aqui.');
        }
        if (preg_match('/\b(whats\s?app|wpp|zap\s?zap|telegram|snap\s?chat|discord|insta\s?gram|me\s+chama\s+no|chama\s+no\s+(pv|privado|direct|dm))\b/iu', Str::ascii($body))) {
            $this->fail('contact_blocked', 'Para segurança, mantenha a conversa aqui no Messenger.');
        }
    }
}
