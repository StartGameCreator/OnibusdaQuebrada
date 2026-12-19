<?php

namespace App\Domains\Rides\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Domains\Rides\Models\Ride;
use App\Domains\Rides\Models\RideDriver;
use App\Domains\Rides\Models\RidePromo;
use App\Domains\Rides\Support\RideCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Promoções com lojistas da quebrada (ADR-059). Dois tipos:
 * - store_coupon: a loja oferece um benefício (ex.: 10% na compra) liberado ao passageiro quando a corrida termina
 *   (opcionalmente só se terminar perto da loja). O app não cobra nada de ninguém: é só o cupom para mostrar na loja.
 * - ride_discount: desconto na corrida, bancado pelo motorista que ADERIR (opt-in no painel). Motorista que não
 *   aderiu não tem desconto. Os valores vêm do banco (regra 11).
 * As lojas são ligadas por link (merchant_url) — o projeto Lojas da Quebrada não é alterado.
 */
class PromoService
{
    private function inArea(RidePromo $p, ?int $municipalityId, ?string $uf): bool
    {
        if ($p->municipality_id) {
            return $municipalityId === $p->municipality_id;
        }

        return ! $p->uf || ($uf && strtoupper($uf) === $p->uf);
    }

    private function catOk(RidePromo $p, string $category): bool
    {
        return ! $p->categories || in_array($category, $p->categories, true);
    }

    private function usedBy(RidePromo $p, int $userId): int
    {
        return $p->kind === 'store_coupon'
            ? DB::table('ride_coupons')->where('ride_promo_id', $p->id)->where('user_id', $userId)->count()
            : Ride::where('ride_promo_id', $p->id)->where('passenger_id', $userId)->whereIn('status', ['completed', ...Ride::ACTIVE])->count();
    }

    /** Promoções vivas para mostrar ao passageiro na região. */
    public function forArea(?int $municipalityId, ?string $uf, ?User $u = null): array
    {
        return RidePromo::live()->orderByDesc('id')->limit(40)->get()
            ->filter(fn ($p) => $this->inArea($p, $municipalityId, $uf))
            ->map(fn ($p) => $p->card() + ['used' => $u ? $this->usedBy($p, $u->id) >= $p->per_user_limit : false,
                'drivers' => $p->kind === 'ride_discount' ? DB::table('ride_promo_drivers')->where('ride_promo_id', $p->id)->count() : null])
            ->values()->all();
    }

    /** Melhor desconto que este motorista topou, para esta corrida. */
    public function bestDiscount(RideDriver $d, string $category, int $price, ?int $municipalityId, ?string $uf, int $userId): array
    {
        $ids = DB::table('ride_promo_drivers')->where('ride_driver_id', $d->id)->pluck('ride_promo_id');
        if ($ids->isEmpty()) {
            return [null, 0];
        }
        $best = [null, 0];
        foreach (RidePromo::live()->where('kind', 'ride_discount')->whereIn('id', $ids)->get() as $p) {
            if (! $this->inArea($p, $municipalityId, $uf) || ! $this->catOk($p, $category) || $this->usedBy($p, $userId) >= $p->per_user_limit) {
                continue;
            }
            $v = $p->discountFor($price);
            if ($v > $best[1]) {
                $best = [$p, $v];
            }
        }

        return $best;
    }

    public function join(RideDriver $d, RidePromo $p, bool $on): void
    {
        if ($p->kind !== 'ride_discount') {
            throw new TrackingException('promo_kind', 'Esta promoção é um cupom da loja; não precisa aderir.', 422);
        }
        if (! $d->approved()) {
            throw new TrackingException('not_approved', 'Seu cadastro ainda não foi aprovado.', 403);
        }
        $on
            ? DB::table('ride_promo_drivers')->insertOrIgnore(['ride_promo_id' => $p->id, 'ride_driver_id' => $d->id, 'created_at' => now()])
            : DB::table('ride_promo_drivers')->where('ride_promo_id', $p->id)->where('ride_driver_id', $d->id)->delete();
    }

    /** Ao concluir: conta o uso do desconto e libera cupons de lojas para o passageiro. */
    public function afterComplete(Ride $ride, ?int $municipalityId, ?string $uf): array
    {
        if ($ride->ride_promo_id) {
            RidePromo::whereKey($ride->ride_promo_id)->increment('uses');
        }
        $issued = [];
        foreach (RidePromo::live()->where('kind', 'store_coupon')->get() as $p) {
            if (! $this->inArea($p, $municipalityId, $uf) || ! $this->catOk($p, $ride->category) || $this->usedBy($p, $ride->passenger_id) >= $p->per_user_limit) {
                continue;
            }
            if ($p->radius_m && $p->merchant_lat !== null && RideCatalog::km($ride->dest_lat, $ride->dest_lng, $p->merchant_lat, $p->merchant_lng) * 1000 > $p->radius_m) {
                continue;
            }
            $code = $p->coupon_code ?: strtoupper(Str::random(8));
            DB::table('ride_coupons')->insert(['ride_promo_id' => $p->id, 'user_id' => $ride->passenger_id, 'ride_id' => $ride->id, 'code' => $code, 'created_at' => now(), 'updated_at' => now()]);
            $p->increment('uses');
            $issued[] = ['title' => $p->title, 'merchant_name' => $p->merchant_name, 'benefit' => $p->benefit, 'code' => $code];
        }
        if ($issued) {
            event(new MessengerEvent('ride.coupons', ['ride_id' => $ride->id, 'coupons' => $issued], [$ride->passenger_id]));
        }

        return $issued;
    }

    public function myCoupons(User $u): array
    {
        return DB::table('ride_coupons as c')->join('ride_promos as p', 'p.id', '=', 'c.ride_promo_id')->where('c.user_id', $u->id)
            ->orderByDesc('c.id')->limit(100)
            ->get(['c.id', 'c.code', 'c.used_at', 'c.created_at', 'p.title', 'p.benefit', 'p.merchant_name', 'p.merchant_url', 'p.merchant_address', 'p.ends_at', 'p.active'])
            ->map(fn ($c) => (array) $c + ['valid' => $c->active && ! $c->used_at && (! $c->ends_at || $c->ends_at > now())])->all();
    }

    public function markCouponUsed(User $u, int $id): void
    {
        DB::table('ride_coupons')->where('id', $id)->where('user_id', $u->id)->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]);
    }
}
