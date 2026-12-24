<?php

namespace App\Domains\Rides\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Rides\Models\Ride;
use App\Domains\Rides\Models\RideDriver;
use App\Domains\Rides\Models\RideMessage;
use App\Domains\Rides\Models\RideRating;
use App\Domains\Rides\Models\RideTariff;
use App\Domains\Rides\Support\RideCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Corridas (ADR-059), no jeito Uber mas mais simples:
 * 1. Passageiro marca origem e destino → vê os motoristas disponíveis perto, cada um com o PRÓPRIO preço (tabela dele),
 *    distância até a origem, nota e formas de pagamento.
 * 2. Escolhe um motorista e a forma de pagamento → o motorista tem ~40 s para aceitar (senão expira e o passageiro
 *    escolhe outro).
 * 3. Aceita → a caminho → "cheguei" → passageiro diz o PIN de 4 dígitos → em viagem → concluída.
 * 4. Pagamento direto ao motorista (dinheiro, Pix ou maquininha). O app não intermedeia dinheiro nesta fase.
 * Status: requested → accepted → arrived → in_progress → completed | cancelled | expired | declined.
 */
class RideService
{
    public function __construct(
        private readonly GoogleGeoService $geo,
        private readonly PromoService $promos,
        private readonly AuditLogger $audit,
    ) {}

    private function cityOf(float $lat, float $lng): ?Municipality
    {
        $k = 'rides:city:'.round($lat, 2).':'.round($lng, 2);
        $id = Cache::remember($k, 86400, function () use ($lat, $lng) {
            $d = 0.6;

            return Municipality::whereBetween('center_lat', [$lat - $d, $lat + $d])->whereBetween('center_lng', [$lng - $d, $lng + $d])
                ->get(['id', 'center_lat', 'center_lng'])
                ->sortBy(fn ($m) => RideCatalog::km($lat, $lng, (float) $m->center_lat, (float) $m->center_lng))->first()?->id;
        });

        return $id ? Municipality::find($id) : null;
    }

    /** Motoristas disponíveis perto de um ponto, com veículo que atende a categoria. */
    private function nearby(float $lat, float $lng, ?string $category, float $radiusKm, int $limit = 30): Collection
    {
        $dLat = $radiusKm / 111.0;
        $dLng = $radiusKm / (111.0 * max(0.2, cos(deg2rad($lat))));
        $fresh = now()->subSeconds((int) config('onibus.rides.driver_stale_seconds'));

        return RideDriver::query()->with(['onlineVehicle', 'user:id,avatar_url'])
            ->where('status', 'approved')->where('is_online', true)->whereNull('current_ride_id')->where('live_at', '>=', $fresh)
            ->whereBetween('live_lat', [$lat - $dLat, $lat + $dLat])->whereBetween('live_lng', [$lng - $dLng, $lng + $dLng])
            ->limit(200)->get()
            ->filter(fn (RideDriver $d) => $d->onlineVehicle && $d->onlineVehicle->status === 'approved' && (! $category || in_array($category, $d->onlineVehicle->categories ?? [], true)))
            ->map(function (RideDriver $d) use ($lat, $lng) {
                $d->setAttribute('pickup_km', RideCatalog::km($lat, $lng, $d->live_lat, $d->live_lng));

                return $d;
            })
            ->filter(fn ($d) => $d->pickup_km <= $radiusKm)->sortBy('pickup_km')->take($limit)->values();
    }

    /**
     * Radar público: motoristas disponíveis por categoria, com posição arredondada (~110 m) e sem identificação
     * (só o primeiro nome aparece depois que o passageiro pede a cotação).
     */
    public function radar(float $lat, float $lng, ?string $category): array
    {
        $list = $this->nearby($lat, $lng, $category, (float) config('onibus.rides.freight_radius_km'), 80);

        return [
            'count' => $list->count(),
            'by_category' => collect(array_keys(RideCatalog::CATEGORIES))->mapWithKeys(fn ($c) => [$c => $list->filter(fn ($d) => in_array($c, $d->onlineVehicle->categories ?? [], true))->count()]),
            'points' => $list->map(fn (RideDriver $d) => ['lat' => round($d->live_lat, 3), 'lng' => round($d->live_lng, 3), 'heading' => $d->live_heading, 'kind' => $d->onlineVehicle->kind,
                'categories' => $d->onlineVehicle->categories])->values(),
        ];
    }

    /** Demanda perto do motorista disponível: só contagens reais, sem endereço nem identificação. */
    public function demand(RideDriver $d, string $category): array
    {
        if (! $d->is_online || $d->live_lat === null || $d->live_lng === null) {
            return ['available' => false, 'requests' => null, 'drivers' => null, 'radius_km' => null, 'minutes' => 60];
        }
        $radius = (float) config($category === 'freight' ? 'onibus.rides.freight_radius_km' : 'onibus.rides.search_radius_km');
        $dLat = $radius / 111.0;
        $dLng = $radius / (111.0 * max(0.2, cos(deg2rad($d->live_lat))));
        $requests = Ride::where('category', $category)->where('created_at', '>=', now()->subHour())
            ->whereBetween('origin_lat', [$d->live_lat - $dLat, $d->live_lat + $dLat])->whereBetween('origin_lng', [$d->live_lng - $dLng, $d->live_lng + $dLng])
            ->get(['id', 'origin_lat', 'origin_lng'])
            ->filter(fn (Ride $r) => RideCatalog::km($d->live_lat, $d->live_lng, (float) $r->origin_lat, (float) $r->origin_lng) <= $radius)->count();
        $drivers = $this->nearby($d->live_lat, $d->live_lng, $category, $radius, 200)->where('id', '!=', $d->id)->count();

        return ['available' => true, 'requests' => $requests, 'drivers' => $drivers, 'radius_km' => $radius, 'minutes' => 60];
    }

    /** Cotação: rota + lista de motoristas com o preço de cada um. */
    public function quote(User $u, array $q): array
    {
        $cat = $q['category'];
        $route = $this->geo->route($q['origin_lat'], $q['origin_lng'], $q['dest_lat'], $q['dest_lng'], $cat === 'moto' ? 'TWO_WHEELER' : 'DRIVE');
        $city = $this->cityOf($q['origin_lat'], $q['origin_lng']);
        $radius = (float) config($cat === 'freight' ? 'onibus.rides.freight_radius_km' : 'onibus.rides.search_radius_km');
        $drivers = $this->nearby($q['origin_lat'], $q['origin_lng'], $cat, $radius);
        $tariffs = RideTariff::whereIn('ride_driver_id', $drivers->pluck('id'))->where('category', $cat)->where('active', true)->get()->keyBy('ride_driver_id');
        $helpers = $cat === 'freight' ? (int) ($q['helpers'] ?? 0) : 0;
        $speed = (float) config('onibus.rides.avg_city_speed_kmh');

        $options = $drivers->filter(fn ($d) => $tariffs->has($d->id))->map(function (RideDriver $d) use ($tariffs, $route, $helpers, $cat, $city, $u, $speed) {
            $price = RideCatalog::price($tariffs[$d->id]->toArray(), $route['distance_m'], $route['duration_s'], $helpers);
            [$promo, $discount] = $this->promos->bestDiscount($d, $cat, $price, $city?->id, $city?->uf, $u->id);

            return [
                'driver' => $d->publicCard(), 'vehicle' => $d->onlineVehicle->only(['kind', 'make', 'model', 'color', 'year', 'seats', 'cargo_note']),
                'pickup_km' => round($d->pickup_km, 1), 'pickup_min' => max(1, (int) round($d->pickup_km * (float) config('onibus.rides.road_factor') / $speed * 60)),
                'per_km_cents' => (int) $tariffs[$d->id]->per_km_cents, // taxa do km à vista do passageiro
                'price_cents' => $price, 'discount_cents' => $discount, 'final_cents' => $price - $discount, 'promo' => $promo ? ['id' => $promo->id, 'title' => $promo->title, 'merchant_name' => $promo->merchant_name] : null,
                'live' => ['lat' => round($d->live_lat, 4), 'lng' => round($d->live_lng, 4)],
            ];
        })->sortBy([['final_cents', 'asc'], ['pickup_km', 'asc']])->values(); // menor preço primeiro; empate: o mais perto

        return [
            'category' => $cat, 'route' => $route, 'helpers' => $helpers,
            'city' => $city ? ['id' => $city->id, 'name' => $city->name, 'uf' => $city->uf] : null,
            'options' => $options,
            'cheapest' => $options->min('final_cents'), 'fastest' => $options->min('pickup_min'),
            'promos' => $this->promos->forArea($city?->id, $city?->uf, $u),
        ];
    }

    public function activeFor(User $u): ?Ride
    {
        $r = Ride::where('passenger_id', $u->id)->whereIn('status', Ride::ACTIVE)->latest('id')->first();

        return $r ? $this->expireIfDue($r) : null;
    }

    /** Pedir a corrida a um motorista escolhido. O preço é recalculado aqui (não vale o do navegador). */
    public function request(User $u, array $q): Ride
    {
        if ($this->activeFor($u)) {
            throw new TrackingException('ride_active', 'Você já tem uma corrida em andamento.', 422);
        }
        $hour = Ride::where('passenger_id', $u->id)->where('created_at', '>=', now()->subHour())->count();
        if ($hour >= (int) config('onibus.rides.requests_per_hour')) {
            throw new TrackingException('too_many', 'Muitos pedidos em pouco tempo. Aguarde um pouco.', 429);
        }
        $cat = $q['category'];
        if (in_array($cat, ['delivery', 'freight'], true) && empty($q['delivery']['what'])) {
            throw new TrackingException('delivery_info', 'Conte o que vai ser levado.', 422);
        }
        $route = $this->geo->route($q['origin_lat'], $q['origin_lng'], $q['dest_lat'], $q['dest_lng'], $cat === 'moto' ? 'TWO_WHEELER' : 'DRIVE');
        $city = $this->cityOf($q['origin_lat'], $q['origin_lng']);
        $helpers = $cat === 'freight' ? (int) ($q['helpers'] ?? 0) : 0;

        $ride = DB::transaction(function () use ($u, $q, $cat, $route, $city, $helpers) {
            /** @var RideDriver|null $d */
            $d = RideDriver::whereKey($q['driver_id'])->lockForUpdate()->first();
            if (! $d || ! $d->availableNow()) {
                throw new TrackingException('driver_unavailable', 'Esse motorista acabou de ficar indisponível. Escolha outro.', 409);
            }
            if ($d->user_id === $u->id) {
                throw new TrackingException('self_ride', 'Você não pode pedir corrida para você mesmo.', 422);
            }
            $v = $d->onlineVehicle;
            if (! $v || ! in_array($cat, $v->categories ?? [], true)) {
                throw new TrackingException('driver_category', 'Esse motorista não atende essa categoria agora.', 409);
            }
            $radius = (float) config($cat === 'freight' ? 'onibus.rides.freight_radius_km' : 'onibus.rides.search_radius_km');
            if (RideCatalog::km($q['origin_lat'], $q['origin_lng'], $d->live_lat, $d->live_lng) > $radius) {
                throw new TrackingException('driver_far', 'Esse motorista se afastou. Atualize a lista.', 409);
            }
            if (! in_array($q['payment_method'], $d->payments(), true)) {
                throw new TrackingException('payment_not_accepted', 'Esse motorista não aceita essa forma de pagamento.', 422);
            }
            $t = RideTariff::where('ride_driver_id', $d->id)->where('category', $cat)->where('active', true)->first()
                ?? throw new TrackingException('driver_category', 'Esse motorista não atende essa categoria agora.', 409);
            $price = RideCatalog::price($t->toArray(), $route['distance_m'], $route['duration_s'], $helpers);
            [$promo, $discount] = $this->promos->bestDiscount($d, $cat, $price, $city?->id, $city?->uf, $u->id);
            // O motorista pode mudar o km a qualquer hora: nunca cobrar mais do que o passageiro viu
            if (isset($q['expected_cents']) && $price - $discount > (int) $q['expected_cents']) {
                throw new TrackingException('price_changed', 'O preço desse motorista mudou. Confira o novo valor e peça de novo.', 409);
            }
            $delivery = null;
            if (! empty($q['delivery'])) {
                $delivery = array_filter(['what' => mb_substr(trim((string) ($q['delivery']['what'] ?? '')), 0, 200),
                    'receiver_name' => mb_substr(trim((string) ($q['delivery']['receiver_name'] ?? '')), 0, 80),
                    'receiver_phone' => preg_replace('/\D/', '', (string) ($q['delivery']['receiver_phone'] ?? '')) ?: null,
                    'size' => in_array($q['delivery']['size'] ?? null, ['small', 'medium', 'large', 'moving'], true) ? $q['delivery']['size'] : null]);
            }
            $ride = Ride::create([
                'code' => strtoupper(Str::random(6)), 'share_token' => Str::random(32), 'passenger_id' => $u->id, 'ride_driver_id' => $d->id, 'ride_vehicle_id' => $v->id,
                'category' => $cat, 'status' => 'requested',
                'origin_lat' => $q['origin_lat'], 'origin_lng' => $q['origin_lng'], 'origin_address' => mb_substr($q['origin_address'], 0, 200),
                'dest_lat' => $q['dest_lat'], 'dest_lng' => $q['dest_lng'], 'dest_address' => mb_substr($q['dest_address'], 0, 200),
                'distance_m' => $route['distance_m'], 'duration_s' => $route['duration_s'], 'polyline' => $route['polyline'], 'route_source' => $route['source'],
                'price_cents' => $price, 'discount_cents' => $discount, 'ride_promo_id' => $promo?->id, 'payment_method' => $q['payment_method'],
                'notes' => isset($q['notes']) ? mb_substr(trim($q['notes']), 0, 300) : null, 'delivery' => $delivery ?: null, 'helpers' => $helpers,
                'start_pin' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
                'expires_at' => now()->addSeconds((int) config('onibus.rides.request_timeout_seconds')),
            ]);
            // Reserva o motorista enquanto ele decide
            $d->update(['current_ride_id' => $ride->id]);

            return $ride;
        });
        $ride->load(['driver.user', 'vehicle', 'passenger']);
        $this->emit($ride, 'ride.requested', driverOnly: true);

        return $ride;
    }

    public function expireIfDue(Ride $r): Ride
    {
        if ($r->status === 'requested' && $r->expires_at && $r->expires_at->isPast()) {
            $this->closeRequest($r, 'expired');
        }

        return $r;
    }

    public function expireDue(): int
    {
        $n = 0;
        Ride::where('status', 'requested')->where('expires_at', '<', now())->get()->each(function (Ride $r) use (&$n) {
            $this->closeRequest($r, 'expired');
            $n++;
        });

        return $n;
    }

    private function closeRequest(Ride $r, string $status): void
    {
        DB::transaction(function () use ($r, $status) {
            $r->update(['status' => $status, 'cancelled_at' => now(), 'cancelled_by' => $status === 'expired' ? 'system' : 'driver']);
            RideDriver::whereKey($r->ride_driver_id)->where('current_ride_id', $r->id)->update(['current_ride_id' => null]);
        });
        $this->emit($r, 'ride.'.$status);
    }

    private function driverRide(RideDriver $d, int $rideId, array $statuses): Ride
    {
        $r = Ride::whereKey($rideId)->where('ride_driver_id', $d->id)->first() ?? throw new TrackingException('ride_not_found', 'Corrida não encontrada.', 404);
        $this->expireIfDue($r);
        if (! in_array($r->status, $statuses, true)) {
            throw new TrackingException('ride_state', 'Essa corrida mudou de situação. Atualize a tela.', 409);
        }

        return $r;
    }

    public function accept(RideDriver $d, int $rideId): Ride
    {
        $r = $this->driverRide($d, $rideId, ['requested']);
        $r->update(['status' => 'accepted', 'accepted_at' => now(), 'expires_at' => null]);
        $this->emit($r, 'ride.accepted');

        return $r;
    }

    public function decline(RideDriver $d, int $rideId): void
    {
        $r = $this->driverRide($d, $rideId, ['requested']);
        $this->closeRequest($r, 'declined');
    }

    public function arrived(RideDriver $d, int $rideId): Ride
    {
        $r = $this->driverRide($d, $rideId, ['accepted']);
        if ($d->live_lat !== null && RideCatalog::km($d->live_lat, $d->live_lng, $r->origin_lat, $r->origin_lng) * 1000 > (int) config('onibus.rides.arrival_radius_m') * 2) {
            throw new TrackingException('not_there', 'Você ainda parece longe do ponto de embarque.', 422);
        }
        $r->update(['status' => 'arrived', 'arrived_at' => now()]);
        $this->emit($r, 'ride.arrived');

        return $r;
    }

    public function start(RideDriver $d, int $rideId, string $pin): Ride
    {
        $r = $this->driverRide($d, $rideId, ['arrived', 'accepted']);
        $tries = Cache::increment("rides:pin:{$r->id}");
        if ($tries > 6) {
            throw new TrackingException('pin_locked', 'Muitas tentativas. Peça ao passageiro para conferir o código no app.', 429);
        }
        if (! hash_equals($r->start_pin, preg_replace('/\D/', '', $pin) ?? '')) {
            throw new TrackingException('pin_wrong', 'Código errado. Peça o código de 4 números que aparece no app do passageiro.', 422);
        }
        $r->update(['status' => 'in_progress', 'started_at' => now(), 'arrived_at' => $r->arrived_at ?? now()]);
        $this->emit($r, 'ride.started');

        return $r;
    }

    /** Conclui. O motorista pode ajustar o valor final só para baixo (ex.: deu desconto, passageiro desceu antes). */
    public function complete(RideDriver $d, int $rideId, ?int $finalCents): Ride
    {
        $r = $this->driverRide($d, $rideId, ['in_progress']);
        $due = max(0, $r->price_cents - $r->discount_cents);
        $final = $finalCents === null ? $due : max(0, min($due, $finalCents));
        DB::transaction(function () use ($r, $d, $final) {
            $r->update(['status' => 'completed', 'completed_at' => now(), 'final_cents' => $final]);
            $d->update(['current_ride_id' => null, 'rides_done' => $d->rides_done + 1]);
        });
        $city = $this->cityOf($r->dest_lat, $r->dest_lng);
        $this->promos->afterComplete($r, $city?->id, $city?->uf);
        $this->emit($r, 'ride.completed');

        return $r;
    }

    public function cancel(User $u, Ride $r, string $by, ?string $reason): Ride
    {
        $this->expireIfDue($r);
        if (! $r->active()) {
            throw new TrackingException('ride_state', 'Essa corrida já terminou.', 409);
        }
        if ($by === 'driver' && $r->status === 'in_progress') {
            throw new TrackingException('ride_state', 'Com a viagem em andamento, conclua a corrida (pode ajustar o valor).', 422);
        }
        DB::transaction(function () use ($r, $by, $reason) {
            $r->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $by, 'cancel_reason' => $reason ? mb_substr($reason, 0, 200) : null]);
            $d = RideDriver::whereKey($r->ride_driver_id)->first();
            if ($d) {
                $d->update(['current_ride_id' => $d->current_ride_id === $r->id ? null : $d->current_ride_id,
                    'rides_cancelled' => $d->rides_cancelled + ($by === 'driver' && $r->accepted_at ? 1 : 0)]);
            }
        });
        $this->audit->log('rides.cancelled', $r, ['by' => $by, 'status_before' => $r->getOriginal('status')], $u->id);
        $this->emit($r, 'ride.cancelled');

        return $r;
    }

    public function message(User $u, Ride $r, string $body): RideMessage
    {
        if (! in_array($r->status, ['accepted', 'arrived', 'in_progress'], true)) {
            throw new TrackingException('chat_closed', 'O chat só funciona durante a corrida.', 422);
        }
        $body = trim(strip_tags($body));
        if ($body === '') {
            throw new TrackingException('empty', 'Escreva uma mensagem.', 422);
        }
        $m = RideMessage::create(['ride_id' => $r->id, 'user_id' => $u->id, 'body' => mb_substr($body, 0, 500), 'created_at' => now()]);
        $other = $u->id === $r->passenger_id ? $r->driver?->user_id : $r->passenger_id;
        if ($other) {
            event(new MessengerEvent('ride.message', ['ride_id' => $r->id, 'message' => $this->msgView($m, $u->id === $r->passenger_id ? 'passenger' : 'driver')], [$other]));
        }

        return $m;
    }

    public function msgView(RideMessage $m, string $from): array
    {
        return ['id' => $m->id, 'from' => $from, 'body' => $m->body, 'at' => $m->created_at?->toIso8601String()];
    }

    public function messages(Ride $r): array
    {
        return $r->messages()->orderBy('id')->limit(200)->get()->map(fn ($m) => $this->msgView($m, $m->user_id === $r->passenger_id ? 'passenger' : 'driver'))->all();
    }

    public function rate(Ride $r, string $by, int $stars, array $tags, ?string $comment): void
    {
        if ($r->status !== 'completed') {
            throw new TrackingException('ride_state', 'Só dá para avaliar corrida concluída.', 422);
        }
        if ($r->completed_at && $r->completed_at->lt(now()->subDays(7))) {
            throw new TrackingException('rating_closed', 'O prazo para avaliar esta corrida acabou.', 422);
        }
        $allowed = $by === 'passenger' ? RideCatalog::RATING_TAGS_DRIVER : RideCatalog::RATING_TAGS_PASSENGER;
        $tags = array_values(array_intersect($tags, $allowed));
        $created = RideRating::firstOrCreate(['ride_id' => $r->id, 'by' => $by], ['stars' => max(1, min(5, $stars)), 'tags' => $tags, 'comment' => $comment ? mb_substr(trim($comment), 0, 400) : null]);
        if (! $created->wasRecentlyCreated) {
            throw new TrackingException('already_rated', 'Você já avaliou esta corrida.', 422);
        }
        if ($by === 'passenger' && $r->ride_driver_id) {
            $agg = RideRating::join('rides', 'rides.id', '=', 'ride_ratings.ride_id')->where('rides.ride_driver_id', $r->ride_driver_id)->where('ride_ratings.by', 'passenger')
                ->selectRaw('AVG(ride_ratings.stars) as a, COUNT(*) as n')->first();
            RideDriver::whereKey($r->ride_driver_id)->update(['rating_avg' => round((float) $agg->a, 2), 'rating_count' => (int) $agg->n]);
        }
    }

    /** Acompanhamento compartilhado: só enquanto a corrida está ativa e até 1 h depois. */
    public function shared(string $token): Ride
    {
        $r = Ride::where('share_token', $token)->first();
        if (! $r || (! $r->active() && ($r->completed_at ?? $r->cancelled_at)?->lt(now()->subHour()))) {
            throw new TrackingException('share_expired', 'Este acompanhamento não está mais disponível.', 404);
        }

        return $this->expireIfDue($r);
    }

    /** Avisa passageiro e motorista (canal privado user.{id}). */
    private function emit(Ride $r, string $name, bool $driverOnly = false): void
    {
        $r->loadMissing(['driver.user', 'vehicle', 'passenger', 'promo']);
        $driverUser = $r->driver?->user_id;
        if ($driverUser) {
            event(new MessengerEvent($name, ['ride' => $r->view('driver')], [$driverUser]));
        }
        if (! $driverOnly) {
            event(new MessengerEvent($name, ['ride' => $r->view('passenger')], [$r->passenger_id]));
        }
    }
}
