<?php

namespace App\Domains\RadioChat\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\RadioChat\Events\RadioChatMessageHidden;
use App\Domains\RadioChat\Events\RadioChatMessagePosted;
use App\Domains\RadioChat\Models\RadioChatMessage;
use App\Domains\RadioChat\Models\RadioChatProfile;
use App\Domains\RadioChat\Models\RadioChatReport;
use App\Domains\RadioChat\Models\RadioChatRoom;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Salas públicas de bate-papo da Rádio da Quebrada.
 * Escolhas de segurança (público jovem): só salas públicas, sem mensagem privada,
 * apelido no lugar do nome, bloqueio de links e de contatos (telefone, e-mail, apps),
 * modo lento, denúncia com ocultação automática e moderação com silenciar/banir.
 */
class RadioChatService
{
    private const RESERVED = ['admin', 'administrador', 'moderador', 'moderacao', 'radio', 'daquebrada', 'radiodaquebrada', 'onibusdaquebrada', 'locutor', 'suporte', 'oficial', 'staff'];

    private const COLORS = ['#FFD500', '#FF6B6B', '#4ADE80', '#60A5FA', '#F472B6', '#C084FC', '#FB923C', '#2DD4BF'];

    public function __construct(private readonly AuditLogger $audit) {}

    public static function isModerator(?User $user): bool
    {
        return (bool) $user?->hasPermission('radio.chat.moderate');
    }

    private function fail(string $code, string $message, int $status = 422): never
    {
        throw new TrackingException($code, $message, $status);
    }

    // ── Perfil ─────────────────────────────────────────────────────────────

    public function saveProfile(User $user, string $nickname, bool $acceptRules, bool $confirmAge, ?string $color = null): RadioChatProfile
    {
        $nickname = trim($nickname);
        if (! preg_match('/^[\p{L}\p{N}_.]{3,24}$/u', $nickname)) {
            $this->fail('invalid_nickname', 'Use de 3 a 24 letras, números, "_" ou ".".');
        }
        $plain = Str::lower(Str::ascii($nickname));
        foreach (self::RESERVED as $r) {
            if (str_contains($plain, $r) && ! self::isModerator($user)) {
                $this->fail('reserved_nickname', 'Esse apelido é reservado. Escolha outro.');
            }
        }
        if ($this->hasBlockedWord($nickname)) {
            $this->fail('blocked_nickname', 'Esse apelido não é permitido.');
        }
        $taken = RadioChatProfile::whereRaw('LOWER(nickname) = ?', [Str::lower($nickname)])->where('user_id', '!=', $user->id)->exists();
        if ($taken) {
            $this->fail('nickname_taken', 'Esse apelido já está em uso.');
        }
        if (! $acceptRules) {
            $this->fail('rules_required', 'Para participar, aceite as regras das salas.');
        }
        if (! $confirmAge) {
            $this->fail('age_required', 'As salas são para quem tem '.config('onibus.radio_chat.min_age').' anos ou mais.');
        }

        $profile = RadioChatProfile::firstOrNew(['user_id' => $user->id]);
        $profile->fill([
            'nickname' => $nickname,
            'color' => in_array($color, self::COLORS, true) ? $color : ($profile->color ?? self::COLORS[$user->id % count(self::COLORS)]),
            'rules_accepted_at' => $profile->rules_accepted_at ?? now(),
            'age_confirmed_at' => $profile->age_confirmed_at ?? now(),
        ])->save();

        return $profile;
    }

    public static function colors(): array
    {
        return self::COLORS;
    }

    // ── Mensagens ──────────────────────────────────────────────────────────

    public function post(User $user, RadioChatRoom $room, string $body, ?int $replyToId = null): RadioChatMessage
    {
        $mod = self::isModerator($user);
        $profile = RadioChatProfile::find($user->id);
        if (! $profile || ! $profile->rules_accepted_at || ! $profile->age_confirmed_at) {
            $this->fail('profile_required', 'Escolha um apelido e aceite as regras para escrever.', 403);
        }
        if ($profile->isBanned()) {
            $this->fail('banned', 'Sua participação nas salas foi suspensa pela moderação.', 403);
        }
        if ($profile->isMuted()) {
            $this->fail('muted', 'Você está silenciado até '.$profile->muted_until->timezone('America/Sao_Paulo')->format('H:i').'.', 403);
        }
        if (! $room->is_active || ($room->is_locked && ! $mod)) {
            $this->fail('room_locked', 'Esta sala está fechada para mensagens agora.', 403);
        }

        $body = trim(preg_replace('/\s+/u', ' ', $body));
        if ($body === '' || mb_strlen($body) > 500) {
            $this->fail('invalid_body', 'Escreva de 1 a 500 caracteres.');
        }
        if (! $mod) {
            $this->filter($body);
            if ($room->slow_mode_seconds > 0 && ! Cache::add("rchat:slow:{$room->id}:{$user->id}", 1, $room->slow_mode_seconds)) {
                $this->fail('slow_mode', "Calma! Nesta sala dá para enviar uma mensagem a cada {$room->slow_mode_seconds} segundos.", 429);
            }
            $last = Cache::get("rchat:last:{$user->id}");
            if ($last && $last === Str::lower($body)) {
                $this->fail('duplicate', 'Você acabou de mandar essa mensagem.', 429);
            }
            Cache::put("rchat:last:{$user->id}", Str::lower($body), 30);
        }

        $reply = $replyToId ? RadioChatMessage::where('radio_chat_room_id', $room->id)->find($replyToId) : null;

        $message = RadioChatMessage::create([
            'radio_chat_room_id' => $room->id,
            'user_id' => $user->id,
            'reply_to_id' => $reply?->id,
            'body' => $body,
        ]);
        $message->setRelation('room', $room)->load('profile', 'replyTo.profile');

        rescue(fn () => event(new RadioChatMessagePosted($message)), report: true);

        return $message;
    }

    /** Recusa links, contatos e palavras bloqueadas (com mensagem explicando o motivo). */
    public function filter(string $body): void
    {
        if (preg_match('~(https?://|www\.|\b[\p{L}\p{N}-]+\.(com|net|org|br|io|gg|me|ly|xyz|app|site|link|tv)\b)~iu', $body)) {
            $this->fail('links_blocked', 'Links não são permitidos nas salas.');
        }
        if (preg_match('/[\w.+-]+@[\w-]+\.[\w.]+/u', $body)) {
            $this->fail('contact_blocked', 'Para sua segurança, não compartilhe e-mail no chat.');
        }
        if (preg_match('/(\d[\s\-.()]*){8,}/', $body)) {
            $this->fail('contact_blocked', 'Para sua segurança, não compartilhe telefone ou documentos no chat.');
        }
        if (preg_match('/\b(whats\s?app|wpp|zap\s?zap|telegram|snap\s?chat|discord|insta\s?gram|me\s+chama\s+no|chama\s+no\s+(pv|privado|direct|dm))\b/iu', Str::ascii($body))) {
            $this->fail('contact_blocked', 'Para sua segurança, não combine conversas fora do chat. Aqui todo mundo conversa junto.');
        }
        if ($this->hasBlockedWord($body)) {
            $this->fail('word_blocked', 'Sua mensagem tem palavras que não são permitidas aqui.');
        }
    }

    private function hasBlockedWord(string $text): bool
    {
        $plain = ' '.preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($text))).' ';
        foreach ((array) config('onibus.radio_chat.blocked_words') as $w) {
            $w = trim(preg_replace('/[^a-z0-9 ]+/', ' ', Str::lower(Str::ascii((string) $w))));
            if ($w !== '' && str_contains($plain, ' '.$w.' ')) {
                return true;
            }
        }

        return false;
    }

    // ── Denúncias e moderação ──────────────────────────────────────────────

    public function report(User $reporter, RadioChatMessage $message, string $reason, ?string $details = null): RadioChatReport
    {
        if ($message->user_id === $reporter->id) {
            $this->fail('own_message', 'Você não pode denunciar a própria mensagem.');
        }

        $report = RadioChatReport::firstOrCreate(
            ['radio_chat_message_id' => $message->id, 'reporter_id' => $reporter->id],
            ['reason' => $reason, 'details' => $details],
        );

        $count = RadioChatReport::where('radio_chat_message_id', $message->id)->where('status', 'open')->count();
        $threshold = (int) config('onibus.radio_chat.auto_hide_reports', 3);
        // "menor em risco" oculta na hora e vai para o topo da fila da moderação
        if (! $message->is_hidden && ($count >= $threshold || $reason === 'menor_em_risco')) {
            $this->hide($message, 'reports');
        }

        return $report;
    }

    public function hide(RadioChatMessage $message, string $reason, ?User $by = null, bool $hidden = true): void
    {
        $message->update(['is_hidden' => $hidden, 'hidden_reason' => $hidden ? $reason : null, 'hidden_by' => $hidden ? $by?->id : null]);
        $message->loadMissing('room');
        rescue(fn () => event(new RadioChatMessageHidden($message->room->slug, $message->id, $hidden)), report: true);
        if ($by) {
            $this->audit->log($hidden ? 'radio.chat.message.hidden' : 'radio.chat.message.restored', $message);
        }
    }

    /** Ações: hide, restore, mute (minutos), ban, unban, dismiss — e fecha as denúncias da mensagem. */
    public function moderate(User $moderator, RadioChatMessage $message, string $action, ?int $minutes = null, ?string $reason = null): void
    {
        DB::transaction(function () use ($moderator, $message, $action, $minutes, $reason) {
            $profile = RadioChatProfile::find($message->user_id);
            match ($action) {
                'hide' => $this->hide($message, 'moderator', $moderator),
                'restore' => $this->hide($message, 'moderator', $moderator, false),
                'mute' => $profile?->update(['muted_until' => now()->addMinutes(max(1, min(10080, $minutes ?? 30)))]),
                'ban' => $profile?->update(['banned_at' => now(), 'ban_reason' => $reason ? mb_substr($reason, 0, 255) : null]),
                'unban' => $profile?->update(['banned_at' => null, 'ban_reason' => null, 'muted_until' => null]),
                'dismiss' => null,
            };
            if (in_array($action, ['mute', 'ban'], true) && ! $message->is_hidden) {
                $this->hide($message, 'moderator', $moderator);
            }
            RadioChatReport::where('radio_chat_message_id', $message->id)->where('status', 'open')
                ->update(['status' => $action === 'dismiss' ? 'dismissed' : 'actioned', 'reviewed_by' => $moderator->id]);
            $this->audit->log('radio.chat.moderation.'.$action, $message, ['author_id' => $message->user_id, 'minutes' => $minutes]);
        });
    }
}
