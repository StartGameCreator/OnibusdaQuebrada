<?php

namespace App\Domains\Pros\Services;

use App\Domains\Communication\Models\UserBlock;
use App\Domains\Identity\Models\User;
use App\Domains\Pros\Models\ProMessage;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProThread;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Conversa do marketplace entre cliente e profissional, sempre ligada a um pedido, contratação ou
 * contato pelo perfil (não é o Messenger social, que continua só entre conexões).
 * Proteções: bloqueio entre usuários, limite de conversas novas e de mensagens, sem links,
 * alerta automático quando aparece pedido de pagamento adiantado.
 */
class ProThreadService
{
    public const SCAM_WARNING = 'Aviso da Daquebrada: nunca pague taxa, sinal ou material adiantado por Pix para quem você não conhece. Combine o pagamento depois de ver o serviço começar.';

    public function __construct(private readonly ProNotifier $notify) {}

    /** Abre (ou reaproveita) a conversa. $requestId/$orderId ligam ao contexto. */
    public function open(int $clientId, ProProfile $p, string $subject, ?int $requestId = null, ?int $orderId = null): ProThread
    {
        $t = ProThread::where('pro_profile_id', $p->id)->where('client_id', $clientId)
            ->when($requestId, fn ($q) => $q->where('pro_request_id', $requestId), fn ($q) => $q->whereNull('pro_request_id'))->first();
        if ($t) {
            if ($orderId && ! $t->pro_order_id) {
                $t->update(['pro_order_id' => $orderId]);
            }

            return $t;
        }

        return ProThread::create(['pro_profile_id' => $p->id, 'client_id' => $clientId, 'pro_request_id' => $requestId, 'pro_order_id' => $orderId, 'subject' => Str::limit($subject, 120, '')]);
    }

    /** Contato direto pelo perfil (cliente → profissional). */
    public function contact(User $u, ProProfile $p, string $body): ProThread
    {
        if ($p->user_id === $u->id) {
            throw new TrackingException('own_profile', 'Este é o seu perfil.', 422);
        }
        if ($p->status !== 'active' || UserBlock::between($u->id, $p->user_id)) {
            throw new TrackingException('cannot_contact', 'Não é possível falar com este profissional.', 403);
        }
        $existing = ProThread::where('pro_profile_id', $p->id)->where('client_id', $u->id)->whereNull('pro_request_id')->exists();
        $key = "pros-thread:{$u->id}";
        if (! $existing && RateLimiter::tooManyAttempts($key, (int) config('onibus.pros.threads_per_day'))) {
            throw new TrackingException('too_many', 'Você abriu muitas conversas hoje. Que tal pedir um orçamento para vários profissionais de uma vez?', 429);
        }
        $t = $this->open($u->id, $p, 'Contato pelo perfil');
        $this->post($u, $t, $body);
        if (! $existing) {
            RateLimiter::hit($key, 86400);
        }

        return $t;
    }

    public function system(ProThread $t, int $senderId, string $body): ProMessage
    {
        $m = ProMessage::create(['pro_thread_id' => $t->id, 'sender_id' => $senderId, 'body' => Str::limit($body, 2000, ''), 'kind' => 'system']);
        $t->update(['last_message_at' => now()]);

        return $m;
    }

    public function post(User $u, ProThread $t, string $body): ProMessage
    {
        $side = $t->sideOf($u->id);
        if (! $side) {
            throw new TrackingException('not_found', 'Conversa não encontrada.', 404);
        }
        $other = $side === 'client' ? $t->profile->user_id : $t->client_id;
        if (UserBlock::between($u->id, $other)) {
            throw new TrackingException('blocked', 'Não é possível mandar mensagem nesta conversa.', 403);
        }
        $body = trim(strip_tags($body));
        if ($body === '') {
            throw new TrackingException('empty', 'Escreva a mensagem.', 422);
        }
        if (ProCatalog::hasLink($body)) {
            throw new TrackingException('link_in_text', 'Por segurança, links não são enviados aqui. Fotos do serviço vão no pedido.', 422);
        }
        $key = "pros-msg:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.pros.messages_per_minute'))) {
            throw new TrackingException('too_many', 'Calma: espere um pouco para mandar mais mensagens.', 429);
        }
        RateLimiter::hit($key, 60);
        $m = ProMessage::create(['pro_thread_id' => $t->id, 'sender_id' => $u->id, 'body' => Str::limit($body, 2000, ''), 'kind' => 'text']);
        if (ProCatalog::scamTerm($body)) {
            $this->system($t, $u->id, self::SCAM_WARNING);
        }
        $t->update(['last_message_at' => now(), $side === 'client' ? 'client_read_at' : 'pro_read_at' => now()]);
        $this->notify->send('message', ['thread_id' => $t->id, 'subject' => $t->subject, 'preview' => Str::limit($body, 80)], [$other]);

        return $m;
    }

    /** Conversas do usuário (como cliente e como profissional). */
    public function inbox(User $u, ?ProProfile $mine): array
    {
        $rows = ProThread::with(['profile.avatar', 'profile.mainCategory', 'client:id,name'])
            ->where(fn ($q) => $q->where('client_id', $u->id)->when($mine, fn ($w) => $w->orWhere('pro_profile_id', $mine->id)))
            ->whereNotNull('last_message_at')->orderByDescNullsLast('last_message_at')->limit(100)->get();

        return $rows->map(function (ProThread $t) use ($u) {
            $side = $t->client_id === $u->id ? 'client' : 'pro';
            $read = $side === 'client' ? $t->client_read_at : $t->pro_read_at;
            $last = $t->messages()->latest('id')->first();

            return ['id' => $t->id, 'side' => $side, 'subject' => $t->subject, 'pro_request_id' => $t->pro_request_id, 'pro_order_id' => $t->pro_order_id,
                'with' => $side === 'client' ? ['name' => $t->profile->name, 'avatar' => $t->profile->avatar?->status === 'ready' ? $t->profile->avatar->toApiArray() : null, 'url_path' => "/p/{$t->profile->slug}"]
                    : ['name' => Str::of((string) $t->client?->name)->explode(' ')->first() ?: 'Cliente', 'avatar' => null, 'url_path' => null],
                'last' => $last ? Str::limit($last->body, 90) : null, 'last_at' => $t->last_message_at?->toIso8601String(),
                'unread' => $t->last_message_at && (! $read || $t->last_message_at->gt($read)) && $last?->sender_id !== $u->id];
        })->values()->all();
    }

    public function unreadCount(User $u, ?ProProfile $mine): int
    {
        return collect($this->inbox($u, $mine))->where('unread', true)->count();
    }

    public function messages(User $u, ProThread $t, ?int $before = null): array
    {
        $side = $t->sideOf($u->id) ?? throw new TrackingException('not_found', 'Conversa não encontrada.', 404);
        $t->update([$side === 'client' ? 'client_read_at' : 'pro_read_at' => now()]);
        $msgs = $t->messages()->when($before, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit(50)->get()->reverse()->values();

        return $msgs->map(fn (ProMessage $m) => ['id' => $m->id, 'mine' => $m->sender_id === $u->id && $m->kind === 'text', 'kind' => $m->kind, 'body' => $m->body, 'at' => $m->created_at?->toIso8601String()])->all();
    }
}
