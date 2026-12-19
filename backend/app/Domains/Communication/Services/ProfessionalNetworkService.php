<?php

namespace App\Domains\Communication\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Communication\Events\ChatMessageSent;
use App\Domains\Communication\Models\ChatMessage;
use App\Domains\Communication\Models\ChatRoom;
use App\Domains\Communication\Models\ChatRoomMember;
use App\Domains\Communication\Models\MessageAttachment;
use App\Domains\Communication\Models\MessageReport;
use App\Domains\Communication\Models\UserBlock;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Company\Enums\MemberStatus;
use App\Domains\Company\Models\Company;
use App\Domains\Company\Models\CompanyMember;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Support\StoppedGuard;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\Terminal;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Support\Collection;

/**
 * Rede exclusiva de profissionais VERIFICADOS (vínculo aprovado). Conversas privadas e grupos por
 * empresa, linha, cidade e terminal; canal oficial de comunicados por empresa.
 */
final class ProfessionalNetworkService
{
    public function __construct(
        private readonly StoppedGuard $stopped,
        private readonly AuditLogger $audit,
    ) {}

    public function isVerified(User $user): bool
    {
        return $user->approvedCompanyIds() !== [] || $user->hasRole(RoleSlug::SuperAdmin, RoleSlug::Moderator, RoleSlug::RegionalAdmin);
    }

    public function assertVerified(User $user): void
    {
        if (! $this->isVerified($user)) {
            throw new TrackingException('not_verified', 'A rede é exclusiva para profissionais com vínculo aprovado.', 403);
        }
        if ($user->chat_suspended_until && $user->chat_suspended_until->isFuture()) {
            throw new TrackingException('chat_suspended', 'Seu acesso à rede está suspenso até '.$user->chat_suspended_until->setTimezone('America/Sao_Paulo')->format('d/m H:i').'.', 403);
        }
    }

    /** Grupos que o profissional pode entrar, conforme empresas, linhas, terminais e cidade. */
    public function availableGroups(User $user): array
    {
        $companyIds = $user->approvedCompanyIds();
        $groups = [];

        foreach (Company::whereIn('id', $companyIds)->get(['id', 'trade_name']) as $c) {
            $groups[] = ['scope' => 'company', 'scope_id' => $c->id, 'name' => "Equipe {$c->trade_name}"];
            $groups[] = ['scope' => 'official', 'scope_id' => $c->id, 'name' => "Comunicados — {$c->trade_name}"];
        }

        $lines = TransitLine::whereIn('company_id', $companyIds)->where('is_active', true)->get(['id', 'code', 'name']);
        foreach ($lines as $l) {
            $groups[] = ['scope' => 'line', 'scope_id' => $l->id, 'name' => "Linha {$l->code}"];
        }

        // Linhas e terminais de QUALQUER empresa são espaços de encontro entre empresas
        $terminalIds = LineVariant::whereIn('transit_line_id', $lines->pluck('id'))
            ->get(['origin_terminal_id', 'destination_terminal_id'])
            ->flatMap(fn ($v) => [$v->origin_terminal_id, $v->destination_terminal_id])->filter()->unique();
        foreach (Terminal::whereIn('id', $terminalIds)->get(['id', 'name']) as $t) {
            $groups[] = ['scope' => 'terminal', 'scope_id' => $t->id, 'name' => $t->name];
        }

        if ($user->municipality_id && ($m = Municipality::find($user->municipality_id))) {
            $groups[] = ['scope' => 'city', 'scope_id' => $m->id, 'name' => "Motoristas de {$m->name}"];
        }

        $joined = ChatRoom::where('type', 'group')
            ->whereHas('members', fn ($q) => $q->where('user_id', $user->id))
            ->get(['scope', 'scope_id'])->map(fn ($r) => $r->scope.':'.$r->scope_id)->all();

        return array_map(fn ($g) => [...$g, 'joined' => in_array($g['scope'].':'.$g['scope_id'], $joined, true)], $groups);
    }

    public function joinGroup(User $user, string $scope, int $scopeId): ChatRoom
    {
        $this->assertVerified($user);
        $match = collect($this->availableGroups($user))->first(fn ($g) => $g['scope'] === $scope && $g['scope_id'] === $scopeId);
        if (! $match) {
            throw new TrackingException('group_not_allowed', 'Você não pode entrar neste grupo.', 403);
        }

        $room = ChatRoom::firstOrCreate(
            ['type' => 'group', 'scope' => $scope, 'scope_id' => $scopeId],
            ['name' => $match['name'], 'only_admins_post' => $scope === 'official', 'created_by' => $user->id],
        );

        // No canal oficial, gestores/responsáveis da empresa são administradores (podem publicar)
        $isManager = $scope === 'official' && $user->belongsToCompany($scopeId, MemberPosition::managers());
        ChatRoomMember::firstOrCreate(['chat_room_id' => $room->id, 'user_id' => $user->id], ['role' => $isManager ? 'admin' : 'member']);

        return $room;
    }

    public function leaveGroup(User $user, ChatRoom $room): void
    {
        abort_if($room->type !== 'group', 422, 'Conversas privadas não podem ser abandonadas, apenas bloqueadas.');
        $room->members()->where('user_id', $user->id)->delete();
    }

    public function directRoom(User $user, User $other): ChatRoom
    {
        $this->assertVerified($user);
        if ($user->id === $other->id || ! $this->isVerified($other)) {
            throw new TrackingException('recipient_not_verified', 'Só é possível conversar com profissionais verificados.', 422);
        }
        if (UserBlock::between($user->id, $other->id)) {
            throw new TrackingException('blocked', 'Não é possível conversar com este profissional.', 403);
        }

        $key = min($user->id, $other->id).':'.max($user->id, $other->id);
        $room = ChatRoom::firstOrCreate(['direct_key' => $key], ['type' => 'direct', 'scope' => 'custom', 'created_by' => $user->id]);
        foreach ([$user->id, $other->id] as $id) {
            ChatRoomMember::firstOrCreate(['chat_room_id' => $room->id, 'user_id' => $id]);
        }

        return $room;
    }

    /** Diretório: profissionais verificados das empresas do usuário + colegas de outras empresas por nome. */
    public function directory(User $user, string $q): Collection
    {
        return User::query()
            ->whereKeyNot($user->id)
            ->whereHas('memberships', fn ($m) => $m->where('status', MemberStatus::Approved->value))
            ->when(trim($q) !== '', fn ($w) => $w->whereLikeText('name', '%'.trim($q).'%'))
            ->with(['memberships' => fn ($m) => $m->where('status', MemberStatus::Approved->value)->with('company:id,trade_name')])
            ->orderBy('name')->limit(30)->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'avatar_url' => $u->avatar_url,
                'companies' => $u->memberships->map(fn (CompanyMember $m) => ['company' => $m->company?->trade_name, 'position' => $m->position->value])->values(),
            ]);
    }

    public function send(User $user, ChatRoom $room, ?string $body, ?MessageAttachment $attachment, ?int $replyToId, ?float $clientSpeedKmh): ChatMessage
    {
        $this->assertVerified($user);
        $member = $room->memberOf($user->id) ?? throw new TrackingException('not_member', 'Você não participa desta conversa.', 403);

        if ($room->only_admins_post && $member->role !== 'admin') {
            throw new TrackingException('announcements_only', 'Somente a gestão da empresa publica neste canal.', 403);
        }
        if ($room->type === 'direct') {
            $other = $room->members()->where('user_id', '!=', $user->id)->value('user_id');
            if ($other && UserBlock::between($user->id, $other)) {
                throw new TrackingException('blocked', 'Não é possível enviar mensagens para este profissional.', 403);
            }
        }

        // Nunca durante a condução
        $session = OperationalSession::active()->where('user_id', $user->id)->first();
        $this->stopped->assert($session, $clientSpeedKmh, 'envie mensagens');

        $msg = $room->messages()->create([
            'sender_id' => $user->id,
            'kind' => $attachment?->kind ?? 'text',
            'body' => $body !== null ? strip_tags($body) : null,
            'attachment_id' => $attachment?->id,
            'reply_to_id' => $replyToId && $room->messages()->whereKey($replyToId)->exists() ? $replyToId : null,
            'is_announcement' => $room->scope === 'official',
        ]);
        $room->update(['last_message_at' => now()]);
        $member->update(['last_read_message_id' => $msg->id]);

        ChatMessageSent::dispatch($msg->load(['sender:id,name', 'attachment']));

        return $msg;
    }

    public function markRead(User $user, ChatRoom $room, int $messageId): void
    {
        $room->members()->where('user_id', $user->id)
            ->where(fn ($q) => $q->whereNull('last_read_message_id')->orWhere('last_read_message_id', '<', $messageId))
            ->update(['last_read_message_id' => $messageId]);
    }

    /** Lista de conversas com não lidas, última mensagem e nome (para privadas, o nome do outro). */
    public function rooms(User $user): Collection
    {
        $memberships = ChatRoomMember::where('user_id', $user->id)->with('room')->get();

        return $memberships->map(function (ChatRoomMember $m) use ($user) {
            $room = $m->room;
            $last = $room->messages()->withTrashed()->with('sender:id,name')->latest('id')->first();
            $unread = $room->messages()->where('id', '>', $m->last_read_message_id ?? 0)->where('sender_id', '!=', $user->id)->count();
            $name = $room->name;
            $otherId = null;
            if ($room->type === 'direct') {
                $other = $room->users()->where('users.id', '!=', $user->id)->first(['users.id', 'users.name']);
                $name = $other?->name ?? 'Conversa';
                $otherId = $other?->id;
            }

            return [
                'id' => $room->id,
                'type' => $room->type,
                'scope' => $room->scope,
                'name' => $name,
                'other_user_id' => $otherId,
                'only_admins_post' => $room->only_admins_post,
                'can_post' => ! $room->only_admins_post || $m->role === 'admin',
                'unread' => $unread,
                'muted' => $m->muted,
                'last_message' => $last ? ['body' => $last->trashed() ? 'Mensagem removida' : ($last->body ?? '['.$last->kind.']'), 'sender_name' => $last->sender?->name, 'created_at' => $last->created_at?->toIso8601ZuluString()] : null,
                'last_message_at' => $room->last_message_at?->toIso8601ZuluString(),
            ];
        })->sortByDesc('last_message_at')->values();
    }

    public function search(User $user, string $q): Collection
    {
        $roomIds = ChatRoomMember::where('user_id', $user->id)->pluck('chat_room_id');

        return ChatMessage::whereIn('chat_room_id', $roomIds)
            ->whereLikeText('body', '%'.addcslashes(trim($q), '%_').'%')
            ->with(['sender:id,name', 'room:id,name,type'])
            ->latest('id')->limit(50)->get()
            ->map(fn (ChatMessage $m) => [...$m->toApiArray(), 'room_name' => $m->room?->name]);
    }

    public function report(User $user, ChatMessage $message, string $reason, ?string $details): MessageReport
    {
        abort_unless($message->room->memberOf($user->id), 403);

        return MessageReport::firstOrCreate(
            ['chat_message_id' => $message->id, 'reporter_id' => $user->id],
            ['reason' => $reason, 'details' => $details ? mb_substr(strip_tags($details), 0, 500) : null],
        );
    }

    public function block(User $user, int $otherId): void
    {
        UserBlock::firstOrCreate(['blocker_id' => $user->id, 'blocked_id' => $otherId]);
    }

    public function unblock(User $user, int $otherId): void
    {
        UserBlock::where('blocker_id', $user->id)->where('blocked_id', $otherId)->delete();
    }

    /** Moderação: remover a mensagem, suspender o autor e/ou arquivar a denúncia. */
    public function moderate(User $moderator, MessageReport $report, string $action, int $suspendDays = 0): void
    {
        $message = $report->message;
        if ($action === 'remove' && $message && ! $message->trashed()) {
            $message->forceFill(['removed_by' => $moderator->id])->save();
            $message->delete();
        }
        if ($suspendDays > 0 && $message?->sender) {
            $message->sender->forceFill(['chat_suspended_until' => now()->addDays($suspendDays)])->save();
        }

        MessageReport::where('chat_message_id', $report->chat_message_id)->where('status', 'open')->update([
            'status' => $action === 'dismiss' ? 'dismissed' : 'actioned',
            'reviewed_by' => $moderator->id,
            'reviewed_at' => now(),
        ]);
        $this->audit->log('chat.report.'.$action, $report, ['suspend_days' => $suspendDays], $moderator->id);
    }
}
