<?php

namespace App\Domains\Pros\Services;

use App\Domains\Communication\Models\UserBlock;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Pros\Models\ProCategory;
use App\Domains\Pros\Models\ProOrder;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProQuote;
use App\Domains\Pros\Models\ProRequest;
use App\Domains\Pros\Models\ProSetting;
use App\Domains\Pros\Models\ProThread;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Pros\Support\ProGeo;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Pedido de orçamento: o cliente descreve o serviço, os profissionais da área recebem o aviso e
 * até N (pro_settings.max_quotes) mandam proposta. O cliente compara, conversa e contrata.
 */
class ProRequestService
{
    public function __construct(
        private readonly ProBillingService $billing,
        private readonly ProProfileService $profiles,
        private readonly ProThreadService $threads,
        private readonly ProNotifier $notify,
    ) {}

    public function create(User $u, array $d, ?ProProfile $target = null): ProRequest
    {
        $cat = ProCategory::with('parent')->whereKey($d['pro_category_id'])->whereNotNull('parent_id')->where('is_active', true)->first()
            ?? throw new TrackingException('invalid_category', 'Escolha o serviço.', 422);
        foreach (['title' => 'Título', 'description' => 'Descrição'] as $k => $label) {
            $this->profiles->guardText($d[$k] ?? null, $label);
        }
        if ($target && ($target->user_id === $u->id || $target->status !== 'active' || UserBlock::between($u->id, $target->user_id))) {
            throw new TrackingException('cannot_request', 'Não é possível pedir orçamento a este profissional.', 403);
        }
        $key = "pros-req:{$u->id}";
        if (RateLimiter::tooManyAttempts($key, (int) config('onibus.pros.requests_per_day'))) {
            throw new TrackingException('too_many', 'Você fez muitos pedidos hoje. Tente amanhã.', 429);
        }
        $point = ProGeo::checked($d['lat'] ?? null, $d['lng'] ?? null, (int) $d['municipality_id'], (int) config('onibus.pros.gps_max_km_from_city'));
        $answers = collect($d['answers'] ?? [])->map(fn ($v) => Str::limit(strip_tags((string) $v), 120, ''))->filter()->take(10)->all();
        $r = ProRequest::create([
            'user_id' => $u->id, 'pro_category_id' => $cat->id, 'target_profile_id' => $target?->id,
            'title' => Str::limit(strip_tags($d['title']), 120, ''), 'description' => Str::limit(strip_tags($d['description']), 3000, ''), 'answers' => $answers,
            'municipality_id' => $d['municipality_id'], 'administrative_region_id' => $d['administrative_region_id'] ?? null, 'neighborhood' => isset($d['neighborhood']) ? Str::limit(strip_tags($d['neighborhood']), 80, '') : null, 'lat' => $point[0] ?? null, 'lng' => $point[1] ?? null,
            'urgency' => $d['urgency'] ?? 'flexible', 'budget_cents' => $d['budget_cents'] ?? null, 'remote_ok' => (bool) ($d['remote_ok'] ?? false),
            'status' => 'open', 'max_quotes' => $target ? 1 : (int) ProSetting::get('max_quotes'), 'expires_at' => now()->addDays((int) ProSetting::get('request_days')),
        ]);
        RateLimiter::hit($key, 86400);
        $pros = $target ? collect([$target]) : $this->matchingPros($r);
        $r->update(['notified_count' => $pros->count()]);
        $this->notify->send('lead', ['request_id' => $r->id, 'title' => $r->title, 'category' => $cat->name, 'municipality' => $r->municipality?->name, 'direct' => (bool) $target], $pros->pluck('user_id')->all());

        return $r;
    }

    /** Municípios cujo centro está a até $km do município do pedido (o próprio sempre entra). */
    private function nearbyMunicipalities(int $municipalityId, int $km): Collection
    {
        $m = Municipality::find($municipalityId, ['id', 'center_lat', 'center_lng', 'uf']);
        if (! $m || $m->center_lat === null) {
            return collect([$municipalityId => 0.0]);
        }
        $deg = $km / 111;
        $rows = Municipality::whereBetween('center_lat', [$m->center_lat - $deg, $m->center_lat + $deg])
            ->whereBetween('center_lng', [$m->center_lng - $deg * 1.2, $m->center_lng + $deg * 1.2])->get(['id', 'center_lat', 'center_lng']);

        return $rows->mapWithKeys(fn ($x) => [$x->id => ProCatalog::km((float) $m->center_lat, (float) $m->center_lng, (float) $x->center_lat, (float) $x->center_lng)])
            ->filter(fn ($dist) => $dist <= $km)->put($municipalityId, 0.0);
    }

    /** O pedido cabe para este profissional? (serviço, registro exigido, área atendida, bloqueio) */
    public function fits(ProProfile $p, ProRequest $r): bool
    {
        if ($p->status !== 'active' || $p->user_id === $r->user_id) {
            return false;
        }
        if ($r->target_profile_id) {
            return $r->target_profile_id === $p->id;
        }
        if (! $p->categories()->whereKey($r->pro_category_id)->exists() || ! $this->profiles->licensedFor($p, $r->category)) {
            return false;
        }
        if ($r->remote_ok && $p->serves_remote) {
            return ! UserBlock::between($p->user_id, $r->user_id);
        }
        $d = ProGeo::distance($p->loadMissing('municipality')->geoPoint(), $r->loadMissing('municipality')->geoPoint());
        $ok = $d !== null ? $d <= max(1, (int) $p->service_radius_km) : $p->municipality_id === $r->municipality_id;

        return $ok && ! UserBlock::between($p->user_id, $r->user_id);
    }

    /** Profissionais avisados de um pedido novo. */
    public function matchingPros(ProRequest $r): Collection
    {
        $r->loadMissing(['category.parent', 'municipality']);
        $council = $r->category->council ?? $r->category->parent?->council;
        $near = $this->nearbyMunicipalities($r->municipality_id, (int) config('onibus.pros.max_radius_km'));
        $blocked = UserBlock::where('blocker_id', $r->user_id)->pluck('blocked_id')->merge(UserBlock::where('blocked_id', $r->user_id)->pluck('blocker_id'))->all();

        return ProProfile::active()->where('user_id', '!=', $r->user_id)->whereNotIn('user_id', $blocked)
            ->whereHas('categories', fn ($q) => $q->whereKey($r->pro_category_id))
            ->when($council, fn ($q) => $q->whereHas('licenses', fn ($l) => $l->where('council', $council)->where('status', 'verified')))
            ->where(fn ($q) => $q->whereIn('municipality_id', $near->keys())->when($r->remote_ok, fn ($w) => $w->orWhere('serves_remote', true)))
            ->with('municipality:id,center_lat,center_lng')->limit((int) config('onibus.pros.max_notified') * 2)
            ->get(['id', 'user_id', 'municipality_id', 'service_radius_km', 'serves_remote', 'lat', 'lng', 'is_available', 'live_lat', 'live_lng', 'live_at'])
            ->filter(function ($p) use ($r, $near) {
                if ($r->remote_ok && $p->serves_remote) {
                    return true;
                }
                // Distância real: GPS do profissional e do cliente (ou centro do município do IBGE)
                $d = ProGeo::distance($p->geoPoint(), $r->geoPoint()) ?? ($near[$p->municipality_id] ?? INF);

                return $d <= max(1, $p->service_radius_km);
            })->sortBy(fn ($p) => ProGeo::distance($p->geoPoint(), $r->geoPoint()) ?? INF)->take((int) config('onibus.pros.max_notified'))->values();
    }

    /** Pedidos abertos na área do profissional (para responder). */
    public function leads(ProProfile $p, array $f = []): array
    {
        $catIds = $p->categories()->pluck('pro_categories.id');
        // pré-filtro por centros de município com folga; a distância exata (GPS) é aplicada depois
        $near = $p->municipality_id ? $this->nearbyMunicipalities($p->municipality_id, max(1, (int) $p->service_radius_km) + 30) : collect();
        $quoted = ProQuote::where('pro_profile_id', $p->id)->pluck('pro_request_id');
        $blocked = UserBlock::where('blocker_id', $p->user_id)->pluck('blocked_id')->merge(UserBlock::where('blocked_id', $p->user_id)->pluck('blocker_id'))->all();
        $rows = ProRequest::with(['category.parent', 'municipality:id,name,uf,center_lat,center_lng', 'region:id,name', 'user:id,name', 'photos'])
            ->where('status', 'open')->where('expires_at', '>', now())->whereColumn('quotes_count', '<', 'max_quotes')
            ->where('user_id', '!=', $p->user_id)->whereNotIn('user_id', $blocked)->whereNotIn('id', $quoted)
            ->where(fn ($q) => $q->where('target_profile_id', $p->id)->orWhere(fn ($w) => $w->whereNull('target_profile_id')->whereIn('pro_category_id', $catIds)
                ->where(fn ($z) => $z->whereIn('municipality_id', $near->keys())->when($p->serves_remote, fn ($r) => $r->orWhere('remote_ok', true)))))
            ->when($f['category_id'] ?? null, fn ($q, $v) => $q->where('pro_category_id', $v))
            ->orderByDesc('target_profile_id')->orderByDesc('id')->limit(60)->get();
        $billing = $this->billing;

        $mine = $p->loadMissing('municipality')->geoPoint();

        return $rows->map(fn ($r) => [$r, ProGeo::distance($mine, $r->geoPoint())])
            ->filter(fn ($x) => $x[0]->target_profile_id === $p->id || (($x[0]->remote_ok && $p->serves_remote) || $x[1] === null || $x[1] <= max(1, (int) $p->service_radius_km)))
            ->filter(fn ($x) => $x[0]->target_profile_id === $p->id || $this->profiles->licensedFor($p, $x[0]->category))
            ->sortBy(fn ($x) => [$x[0]->target_profile_id === $p->id ? 0 : 1, -$x[0]->id])
            ->map(fn ($x) => [...$x[0]->leadCard(), 'distance_km' => $x[1] !== null ? round($x[1], 1) : null,
                'credit_cost' => $billing->enabled() ? $billing->creditCost($x[0]) : 0])->values()->all();
    }

    public function quote(ProProfile $p, ProRequest $r, array $d): ProQuote
    {
        $this->profiles->guardText($d['message'], 'Proposta');
        if (! $this->fits($p, $r)) {
            throw new TrackingException('not_for_you', 'Este pedido não é da sua área ou serviço (ou exige registro profissional conferido).', 403);
        }
        if (ProQuote::where('pro_request_id', $r->id)->where('pro_profile_id', $p->id)->exists()) {
            throw new TrackingException('already_quoted', 'Você já mandou proposta para este pedido.', 422);
        }
        $q = DB::transaction(function () use ($p, $r, $d) {
            $req = ProRequest::whereKey($r->id)->lockForUpdate()->first();
            if (! $req->isOpen()) {
                throw new TrackingException('request_closed', 'Este pedido já fechou ou recebeu todas as propostas.', 422);
            }
            $charge = $this->billing->quoteCharge($p, $req);
            $q = ProQuote::create([
                'pro_request_id' => $req->id, 'pro_profile_id' => $p->id, 'message' => Str::limit(strip_tags($d['message']), 2000, ''),
                'price_cents' => $d['price_cents'] ?? null, 'price_type' => $d['price_type'], 'available_from' => $d['available_from'] ?? null, 'duration_days' => $d['duration_days'] ?? null,
                'status' => 'sent', 'charged' => $charge['mode'], 'credits_spent' => $charge['credits'], 'response_minutes' => (int) $req->created_at->diffInMinutes(now()),
            ]);
            if ($charge['mode'] === 'credits') {
                $this->billing->move($p, -$charge['credits'], 'quote', "quote:{$q->id}", "Proposta para o pedido #{$req->id}");
            }
            $req->increment('quotes_count');

            return $q;
        });
        $t = $this->threads->open($r->user_id, $p, $r->title, $r->id);
        $price = $q->price_cents ? ' · '.(ProCatalog::QUOTE_PRICE_TYPES[$q->price_type] ?? '').' R$ '.number_format($q->price_cents / 100, 2, ',', '.') : '';
        $this->threads->system($t, $p->user_id, "Proposta enviada{$price}.\n\n".$q->message);
        $this->refreshResponseTime($p);
        $this->notify->send('quote', ['request_id' => $r->id, 'title' => $r->title, 'pro' => $p->name], [$r->user_id]);

        return $q;
    }

    private function refreshResponseTime(ProProfile $p): void
    {
        $mins = ProQuote::where('pro_profile_id', $p->id)->latest('id')->limit(20)->pluck('response_minutes')->filter(fn ($m) => $m !== null)->sort()->values();
        if ($mins->isNotEmpty()) {
            $p->update(['response_minutes' => (int) $mins[intdiv($mins->count(), 2)], 'last_active_at' => now()]);
        }
    }

    /** Propostas de um pedido, para o cliente comparar (marca como vistas). */
    public function quotesFor(User $u, ProRequest $r): array
    {
        abort_unless($r->user_id === $u->id, 404);
        $quotes = $r->quotes()->with(['profile.avatar', 'profile.mainCategory', 'profile.municipality:id,name,uf', 'profile.region:id,name', 'profile.licenses', 'profile.plan'])->orderBy('id')->get();
        ProQuote::whereIn('id', $quotes->whereNull('viewed_at')->pluck('id'))->update(['viewed_at' => now(), 'status' => DB::raw("CASE WHEN status = 'sent' THEN 'viewed' ELSE status END")]);

        return $quotes->map(fn ($q) => [...$q->card(), 'pro' => $q->profile->card(),
            'thread_id' => ProThread::where('pro_profile_id', $q->pro_profile_id)->where('client_id', $u->id)->where('pro_request_id', $r->id)->value('id')])->all();
    }

    /** Cliente contrata a proposta: fecha o pedido e cria a contratação já combinada. */
    public function accept(User $u, ProQuote $q, ?string $address = null): ProOrder
    {
        $r = $q->request;
        abort_unless($r->user_id === $u->id, 404);
        if (! in_array($r->status, ['open', 'closed'], true) || ! in_array($q->status, ['sent', 'viewed'], true)) {
            throw new TrackingException('cannot_accept', 'Esta proposta não pode mais ser aceita.', 422);
        }
        $order = DB::transaction(function () use ($u, $q, $r, $address) {
            $q->update(['status' => 'accepted']);
            ProQuote::where('pro_request_id', $r->id)->whereKeyNot($q->id)->whereIn('status', ['sent', 'viewed'])->update(['status' => 'declined']);
            $r->update(['status' => 'hired', 'hired_quote_id' => $q->id, 'closed_at' => now()]);

            return ProOrder::create(['pro_profile_id' => $q->pro_profile_id, 'client_id' => $u->id, 'source' => 'quote', 'pro_request_id' => $r->id, 'pro_quote_id' => $q->id,
                'title' => $r->title, 'details' => $r->description, 'price_cents' => $q->price_cents, 'address' => $address ? Str::limit(strip_tags($address), 300, '') : null,
                'municipality_id' => $r->municipality_id, 'status' => 'accepted', 'accepted_at' => now()]);
        });
        $t = $this->threads->open($u->id, $q->profile, $r->title, $r->id, $order->id);
        $this->threads->system($t, $u->id, 'O cliente escolheu sua proposta. Combinem dia, hora e pagamento por aqui (o pagamento é direto entre vocês).');
        $this->notify->send('hired', ['order_id' => $order->id, 'title' => $r->title], [$q->profile->user_id]);

        return $order;
    }

    public function decline(User $u, ProQuote $q): void
    {
        abort_unless($q->request->user_id === $u->id, 404);
        if (in_array($q->status, ['sent', 'viewed'], true)) {
            $q->update(['status' => 'declined']);
        }
    }

    /** Cliente para de receber propostas (closed) ou cancela (cancelled). */
    public function close(User $u, ProRequest $r, bool $cancel): void
    {
        abort_unless($r->user_id === $u->id, 404);
        if ($r->status === 'open') {
            $r->update(['status' => $cancel ? 'cancelled' : 'closed', 'closed_at' => now()]);
            if ($cancel) {
                $this->refundUnviewed($r);
            }
        }
    }

    /** Devolve créditos de propostas que o cliente nunca viu (pedido expirado, cancelado ou removido). */
    public function refundUnviewed(ProRequest $r, bool $all = false): void
    {
        if (! $all && ! ProSetting::get('refund_unviewed')) {
            return;
        }
        ProQuote::with('profile')->where('pro_request_id', $r->id)->where('charged', 'credits')->where('credits_spent', '>', 0)
            ->when(! $all, fn ($q) => $q->whereNull('viewed_at'))->get()
            ->each(function ($q) {
                $this->billing->move($q->profile, $q->credits_spent, 'refund', "quote:{$q->id}", "Devolução: pedido #{$q->pro_request_id}");
                $q->update(['credits_spent' => 0, 'charged' => 'free']);
            });
    }

    public function expire(): int
    {
        $n = 0;
        ProRequest::where('status', 'open')->where('expires_at', '<=', now())->limit(500)->get()->each(function ($r) use (&$n) {
            $r->update(['status' => 'expired', 'closed_at' => now()]);
            $this->refundUnviewed($r);
            $n++;
        });

        return $n;
    }
}
