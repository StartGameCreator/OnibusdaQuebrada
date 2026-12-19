<?php

namespace App\Domains\Gambiras\Services;

use App\Domains\Communication\Models\UserBlock;
use App\Domains\Gambiras\Models\GambiraChat;
use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Gambiras\Models\GambiraMessage;
use App\Domains\Gambiras\Models\GambiraProfile;
use App\Domains\Gambiras\Models\GambiraReport;
use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Chat por anúncio (como nos classificados): texto, proposta de preço e proposta de gambira
 * (oferecer um anúncio seu em troca). Só maiores de 18 com perfil no Gambiras; bloqueio vale no
 * ecossistema todo; denúncia leva à moderação só o trecho da conversa. A primeira mensagem de
 * cada conversa traz um aviso automático de segurança.
 */
class GambiraChatService
{
    public function __construct(private readonly GambiraListingService $listings) {}

    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    public function chat(User $u, int $id): GambiraChat
    {
        $c = GambiraChat::find($id);
        if (! $c || ! $c->hasUser($u->id)) {
            $this->fail('not_found', 'Conversa não encontrada.', 404);
        }

        return $c;
    }

    public function start(User $u, GambiraListing $l): GambiraChat
    {
        $this->listings->requireProfile($u);
        if ($l->user_id === $u->id) {
            $this->fail('own_listing', 'Este anúncio é seu.');
        }
        if ($l->status !== 'active') {
            $this->fail('unavailable', 'Este anúncio não está mais disponível.', 410);
        }
        if (UserBlock::between($u->id, $l->user_id) || GambiraProfile::whereKey($l->user_id)->whereNotNull('banned_at')->exists()) {
            $this->fail('unavailable', 'Não é possível conversar sobre este anúncio.', 403);
        }
        $existing = GambiraChat::where('gambira_listing_id', $l->id)->where('buyer_id', $u->id)->first();
        if ($existing) {
            return $existing;
        }
        $key = "gambira-chat-new:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.gambiras.new_chats_per_day'))) {
            $this->fail('too_many', 'Você iniciou muitas conversas hoje. Tente amanhã.', 429);
        }
        RateLimiter::hit($key, 86400);

        return DB::transaction(function () use ($u, $l) {
            $c = GambiraChat::create(['gambira_listing_id' => $l->id, 'buyer_id' => $u->id, 'seller_id' => $l->user_id]);
            $this->system($c, 'Dica de segurança: combine a entrega em lugar movimentado (como um terminal de ônibus), confira o produto antes de pagar e nunca faça Pix ou depósito antecipado. Converse sempre por aqui.');
            $l->increment('chats_count');

            return $c;
        });
    }

    private function system(GambiraChat $c, string $text): GambiraMessage
    {
        $m = GambiraMessage::create(['gambira_chat_id' => $c->id, 'sender_id' => null, 'kind' => 'system', 'body' => $text]);
        $c->update(['last_message_id' => $m->id, 'last_message_at' => now()]);

        return $m;
    }

    /** $kind: text | offer | trade */
    public function send(User $u, GambiraChat $c, string $kind, array $d): GambiraMessage
    {
        $this->listings->requireProfile($u);
        $other = $c->otherId($u->id);
        if (UserBlock::between($u->id, $other)) {
            $this->fail('blocked', 'Não é possível enviar mensagens nesta conversa.', 403);
        }
        $key = "gambira-msg:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.gambiras.messages_per_minute'))) {
            $this->fail('slow_down', 'Muitas mensagens seguidas. Espere um pouco.', 429);
        }
        RateLimiter::hit($key, 60);
        $l = $c->listing;
        $attrs = ['gambira_chat_id' => $c->id, 'sender_id' => $u->id, 'kind' => $kind];
        if ($kind === 'text') {
            $body = trim(str_replace("\0", '', (string) ($d['body'] ?? '')));
            if ($body === '' || mb_strlen($body) > 1500) {
                $this->fail('invalid_length', 'A mensagem precisa ter entre 1 e 1500 caracteres.');
            }
            $attrs['body'] = $body;
        } elseif ($kind === 'offer') {
            if ($c->buyer_id !== $u->id || $l->deal !== 'sale') {
                $this->fail('invalid', 'Propostas de preço são feitas por quem quer comprar.');
            }
            $attrs['offer_cents'] = (int) $d['offer_cents'];
            $attrs['body'] = isset($d['body']) ? Str::limit(trim((string) $d['body']), 300, '') : null;
        } elseif ($kind === 'trade') {
            if ($c->buyer_id !== $u->id || ! ($l->accepts_trade || $l->deal === 'trade')) {
                $this->fail('invalid', 'Este anúncio não aceita gambira.');
            }
            $mine = GambiraListing::where('id', $d['trade_listing_id'] ?? 0)->where('user_id', $u->id)->where('status', 'active')->first();
            if (! $mine) {
                $this->fail('invalid_trade', 'Escolha um anúncio seu que esteja no ar para oferecer na troca.');
            }
            $attrs['trade_listing_id'] = $mine->id;
            $attrs['body'] = isset($d['body']) ? Str::limit(trim((string) $d['body']), 300, '') : null;
        }
        $m = DB::transaction(function () use ($c, $u, $attrs) {
            $m = GambiraMessage::create($attrs);
            $c->update(['last_message_id' => $m->id, 'last_message_at' => now(), $c->role($u->id).'_read_id' => $m->id, 'buyer_archived' => false, 'seller_archived' => false]);

            return $m;
        });
        rescue(fn () => event(new MessengerEvent('gambiras.message', ['chat_id' => $c->id, 'message' => $m->toApiArray()], [$u->id, $other])), report: false);

        return $m;
    }

    /** Anunciante responde a uma proposta. */
    public function answer(User $u, GambiraChat $c, GambiraMessage $offer, bool $accept): GambiraMessage
    {
        if ($c->seller_id !== $u->id || $offer->gambira_chat_id !== $c->id || ! in_array($offer->kind, ['offer', 'trade'], true) || $offer->answer) {
            $this->fail('invalid', 'Proposta inválida.');
        }
        $offer->update(['answer' => $accept ? 'accepted' : 'declined']);
        $what = $offer->kind === 'offer' ? 'a proposta de R$ '.number_format($offer->offer_cents / 100, 2, ',', '.') : 'a proposta de gambira';
        $this->system($c, $accept ? "O anunciante aceitou {$what}. Combinem o encontro por aqui." : "O anunciante recusou {$what}.");
        rescue(fn () => event(new MessengerEvent('gambiras.message', ['chat_id' => $c->id], [$c->buyer_id, $c->seller_id])), report: false);

        return $offer;
    }

    /** Anunciante marca "negócio fechado com esta pessoa": encerra o anúncio e libera as avaliações. */
    public function closeDeal(User $u, GambiraChat $c): GambiraChat
    {
        if ($c->seller_id !== $u->id) {
            $this->fail('invalid', 'Só o anunciante pode marcar o negócio como fechado.');
        }
        if ($c->deal_closed_at) {
            return $c;
        }
        DB::transaction(function () use ($c) {
            $c->update(['deal_closed_at' => now()]);
            $c->listing->update(['status' => 'sold', 'featured_until' => null]);
            GambiraProfile::whereIn('user_id', [$c->buyer_id, $c->seller_id])->increment('deals_count');
            $this->system($c, 'Negócio fechado! Agora vocês podem avaliar um ao outro.');
        });

        return $c;
    }

    public function review(User $u, GambiraChat $c, int $stars, ?string $comment): void
    {
        if (! $c->deal_closed_at) {
            $this->fail('deal_not_closed', 'A avaliação abre depois que o anunciante marca o negócio como fechado.');
        }
        $to = $c->otherId($u->id);
        DB::table('gambira_reviews')->updateOrInsert(['gambira_chat_id' => $c->id, 'from_user_id' => $u->id], [
            'to_user_id' => $to, 'stars' => max(1, min(5, $stars)), 'comment' => $comment ? Str::limit(strip_tags($comment), 300, '') : null, 'updated_at' => now(), 'created_at' => now(),
        ]);
        $agg = DB::table('gambira_reviews')->where('to_user_id', $to)->selectRaw('avg(stars) as a, count(*) as n')->first();
        GambiraProfile::whereKey($to)->update(['rating' => round((float) $agg->a, 2), 'ratings_count' => (int) $agg->n]);
    }

    public function read(User $u, GambiraChat $c): void
    {
        $c->update([$c->role($u->id).'_read_id' => (int) $c->last_message_id]);
    }

    public function chats(User $u, bool $archived = false): Collection
    {
        $rows = GambiraChat::where(fn ($w) => $w->where(fn ($b) => $b->where('buyer_id', $u->id)->where('buyer_archived', $archived))->orWhere(fn ($s) => $s->where('seller_id', $u->id)->where('seller_archived', $archived)))
            ->with(['listing.photos', 'listing.category'])->orderByDescNullsLast('last_message_at')->limit(100)->get();
        $profiles = GambiraProfile::with('user:id,avatar_url')->whereIn('user_id', $rows->map->otherId($u->id))->get()->keyBy('user_id');
        $last = GambiraMessage::whereIn('id', $rows->pluck('last_message_id'))->get()->keyBy('id');

        return $rows->map(function (GambiraChat $c) use ($u, $profiles, $last) {
            $role = $c->role($u->id);
            $m = $last[$c->last_message_id] ?? null;

            return [
                'id' => $c->id,
                'role' => $role,
                'listing' => ['id' => $c->listing->id, 'title' => $c->listing->title, 'status' => $c->listing->status, 'price_cents' => $c->listing->price_cents, 'deal' => $c->listing->deal, 'thumb' => $c->listing->cover()?->toApiArray()['thumb'] ?? null],
                'person' => $profiles[$c->otherId($u->id)]?->card(),
                'last' => $m ? ['kind' => $m->kind, 'text' => $m->kind === 'offer' ? 'Proposta de R$ '.number_format($m->offer_cents / 100, 2, ',', '.') : ($m->kind === 'trade' ? 'Proposta de gambira' : Str::limit((string) $m->body, 80)), 'mine' => $m->sender_id === $u->id, 'at' => $m->created_at?->toIso8601String()] : null,
                'unread' => GambiraMessage::where('gambira_chat_id', $c->id)->where('id', '>', $role === 'buyer' ? $c->buyer_read_id : $c->seller_read_id)->where(fn ($w) => $w->whereNull('sender_id')->orWhere('sender_id', '!=', $u->id))->count(),
                'deal_closed' => (bool) $c->deal_closed_at,
            ];
        });
    }

    public function messages(User $u, GambiraChat $c, ?int $before): array
    {
        $rows = GambiraMessage::where('gambira_chat_id', $c->id)->when($before, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit(50)->get()->reverse()->values();
        $other = $c->otherId($u->id);

        return [
            'messages' => $rows->map->toApiArray()->all(),
            'role' => $c->role($u->id),
            'other_read_id' => $c->role($u->id) === 'buyer' ? $c->seller_read_id : $c->buyer_read_id,
            'person' => GambiraProfile::with(['user:id,avatar_url', 'municipality:id,name'])->find($other)?->card(),
            'listing' => $c->listing->loadMissing(['photos', 'category', 'municipality:id,name,uf', 'region:id,name'])->card() + ['status' => $c->listing->status],
            'deal_closed' => (bool) $c->deal_closed_at,
            'my_review' => DB::table('gambira_reviews')->where('gambira_chat_id', $c->id)->where('from_user_id', $u->id)->first(['stars', 'comment']),
            'blocked' => UserBlock::between($u->id, $other),
        ];
    }

    public function archive(User $u, GambiraChat $c, bool $on): void
    {
        $c->update([$c->role($u->id).'_archived' => $on]);
    }

    public function report(User $u, GambiraChat $c, string $reason, ?string $details, bool $block): void
    {
        $other = $c->otherId($u->id);
        $evidence = GambiraMessage::where('gambira_chat_id', $c->id)->orderByDesc('id')->limit(25)->get()->reverse()->values()
            ->map(fn ($m) => ['from' => $m->sender_id === null ? 'system' : ($m->sender_id === $other ? 'reported' : 'reporter'), 'kind' => $m->kind, 'body' => $m->body, 'offer_cents' => $m->offer_cents, 'at' => $m->created_at?->toIso8601String()])->all();
        GambiraReport::create(['reporter_id' => $u->id, 'gambira_chat_id' => $c->id, 'gambira_listing_id' => $c->gambira_listing_id, 'reported_user_id' => $other, 'reason' => $reason, 'details' => $details, 'evidence' => $evidence]);
        if ($block) {
            UserBlock::firstOrCreate(['blocker_id' => $u->id, 'blocked_id' => $other]);
        }
    }

    public function unreadTotal(User $u): int
    {
        return $this->chats($u)->sum(fn ($c) => $c['unread'] > 0 ? 1 : 0);
    }
}
