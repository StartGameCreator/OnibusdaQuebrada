<?php

namespace App\Domains\Barbearia\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Barbearia\Engine\Coupon as CouponRule;
use App\Domains\Barbearia\Models\Campaign;
use App\Domains\Barbearia\Models\Coupon;
use App\Domains\Barbearia\Models\Notice;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Models\StoreProduct;
use App\Domains\Barbearia\Support\BbCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Clientes da barbearia e campanhas (ADR-088, LGPD):
 * - a lista mostra quem já foi atendido (agendamento ou caixa), com visitas, última visita e quanto gastou;
 * - campanha só chega a quem marcou "quero receber ofertas desta barbearia" (bb_follows.offers) e pode sair quando quiser;
 * - entrega na caixa de avisos do site (e em tempo real) — sem disparo de WhatsApp, SMS ou e-mail em massa;
 * - limite de campanhas por mês por barbearia, para não virar spam.
 */
class CrmService
{
    public function __construct(private readonly BbNotifier $notifier, private readonly AuditLogger $audit) {}

    public function follow(User $u, Shop $shop, bool $offers): void
    {
        $now = now();
        $row = DB::table('bb_follows')->where('shop_id', $shop->id)->where('user_id', $u->id)->first();
        if ($row) {
            DB::table('bb_follows')->where('shop_id', $shop->id)->where('user_id', $u->id)
                ->update(['offers' => $offers, 'offers_at' => $offers && ! $row->offers ? $now : ($offers ? $row->offers_at : null), 'updated_at' => $now]);
        } else {
            DB::table('bb_follows')->insert(['shop_id' => $shop->id, 'user_id' => $u->id, 'offers' => $offers, 'offers_at' => $offers ? $now : null,
                'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function unfollow(User $u, Shop $shop): void
    {
        DB::table('bb_follows')->where('shop_id', $shop->id)->where('user_id', $u->id)->delete();
    }

    /** Clientes com conta + avulsos do caixa, com estatísticas. */
    public function clients(Shop $shop, array $f): array
    {
        $done = DB::table('bb_appointments')->where('shop_id', $shop->id)->where('status', 'done')->whereNotNull('customer_user_id')
            ->selectRaw('customer_user_id as user_id, count(*) as visits, max(starts_at) as last_visit, sum(total_cents) as spent')->groupBy('customer_user_id')->get()->keyBy('user_id');
        $sales = DB::table('bb_sales')->where('shop_id', $shop->id)->whereNull('cancelled_at')->whereNotNull('customer_user_id')->whereNull('appointment_id')
            ->selectRaw('customer_user_id as user_id, count(*) as visits, max(created_at) as last_visit, sum(total_cents) as spent')->groupBy('customer_user_id')->get()->keyBy('user_id');
        $follows = DB::table('bb_follows')->where('shop_id', $shop->id)->get()->keyBy('user_id');
        $ids = collect($done->keys())->merge($sales->keys())->merge($follows->keys())->unique()->values();
        $users = User::whereIn('id', $ids)->get(['id', 'name', 'avatar_url'])->keyBy('id');
        $rows = $ids->map(function ($id) use ($done, $sales, $follows, $users) {
            $a = $done[$id] ?? null;
            $s = $sales[$id] ?? null;
            $last = max((string) ($a->last_visit ?? ''), (string) ($s->last_visit ?? ''));

            return ['user_id' => (int) $id, 'name' => $users[$id]->name ?? 'Cliente', 'avatar_url' => $users[$id]->avatar_url ?? null,
                'visits' => (int) ($a->visits ?? 0) + (int) ($s->visits ?? 0), 'spent_cents' => (int) ($a->spent ?? 0) + (int) ($s->spent ?? 0),
                'last_visit' => $last !== '' ? Carbon::parse($last)->toIso8601String() : null, 'follows' => isset($follows[$id]),
                'offers' => (bool) ($follows[$id]->offers ?? false)];
        });
        if (! empty($f['q'])) {
            $q = mb_strtolower($f['q']);
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower($r['name']), $q));
        }
        if (! empty($f['offers'])) {
            $rows = $rows->where('offers', true);
        }
        if (! empty($f['inactive_days'])) {
            $limit = now()->subDays((int) $f['inactive_days']);
            $rows = $rows->filter(fn ($r) => $r['last_visit'] && Carbon::parse($r['last_visit'])->lt($limit));
        }
        $rows = $rows->sortByDesc('last_visit')->values();
        $walkins = DB::table('bb_sales')->where('shop_id', $shop->id)->whereNull('cancelled_at')->whereNull('customer_user_id')->count();

        return ['clients' => $rows->take(500)->values(), 'total' => $rows->count(), 'offers_total' => $follows->where('offers', true)->count(),
            'walkin_sales' => $walkins];
    }

    /** Quem recebe a campanha: só quem aceitou ofertas, filtrado pelo público escolhido. */
    public function audience(Shop $shop, array $aud): array
    {
        $q = DB::table('bb_follows')->where('shop_id', $shop->id)->where('offers', true);
        $type = $aud['type'] ?? 'all';
        if ($type === 'inactive') {
            $days = max(7, min(365, (int) ($aud['days'] ?? 30)));
            $recent = DB::table('bb_appointments')->where('shop_id', $shop->id)->where('status', 'done')->where('starts_at', '>=', now()->subDays($days))
                ->whereNotNull('customer_user_id')->pluck('customer_user_id');
            $q->whereNotIn('user_id', $recent);
        } elseif ($type === 'service') {
            $users = DB::table('bb_appointments')->join('bb_appointment_items', 'bb_appointment_items.appointment_id', '=', 'bb_appointments.id')
                ->where('bb_appointments.shop_id', $shop->id)->where('bb_appointments.status', 'done')->where('bb_appointment_items.service_id', (int) ($aud['service_id'] ?? 0))
                ->whereNotNull('bb_appointments.customer_user_id')->distinct()->pluck('bb_appointments.customer_user_id');
            $q->whereIn('user_id', $users);
        }

        return $q->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }

    public function saveCampaign(Shop $shop, array $d, int $by, ?int $id = null): Campaign
    {
        $aud = ['type' => in_array($d['audience']['type'] ?? 'all', ['all', 'inactive', 'service'], true) ? $d['audience']['type'] : 'all'];
        if ($aud['type'] === 'inactive') {
            $aud['days'] = max(7, min(365, (int) ($d['audience']['days'] ?? 30)));
        }
        if ($aud['type'] === 'service') {
            $aud['service_id'] = (int) ($d['audience']['service_id'] ?? 0);
            DB::table('bb_services')->where('shop_id', $shop->id)->where('id', $aud['service_id'])->exists()
                || throw new TrackingException('invalid_service', 'Serviço inválido no público.', 422);
        }
        $kind = in_array($d['kind'] ?? '', ['discount', 'product', 'news'], true) ? $d['kind'] : 'news';
        $product = null;
        if ($kind === 'product' && ! empty($d['store_product_id'])) {
            $product = StoreProduct::where('in_stock', true)->find($d['store_product_id'])
                ?? throw new TrackingException('invalid_product', 'Produto da loja não encontrado.', 422);
        }
        $f = ['title' => BbCatalog::clean($d['title'], 80), 'message' => BbCatalog::clean($d['message'], 500), 'kind' => $kind, 'audience' => $aud,
            'store_product_id' => $product?->id];
        if (! $f['title'] || ! $f['message']) {
            throw new TrackingException('invalid_campaign', 'Título e mensagem são obrigatórios.', 422);
        }

        return DB::transaction(function () use ($shop, $d, $by, $id, $f, $kind) {
            $c = $id ? Campaign::where('shop_id', $shop->id)->where('status', 'draft')->findOrFail($id) : new Campaign(['shop_id' => $shop->id, 'status' => 'draft', 'created_by' => $by]);
            if ($kind === 'discount') {
                $cp = $d['coupon'] ?? [];
                $code = CouponRule::normalizeCode((string) ($cp['code'] ?? ''));
                if (strlen($code) < 4 || strlen($code) > 20) {
                    throw new TrackingException('invalid_coupon', 'Código do cupom com 4 a 20 letras ou números.', 422);
                }
                $ck = ($cp['kind'] ?? 'percent') === 'fixed' ? 'fixed' : 'percent';
                $val = $ck === 'percent' ? max(100, min(9000, (int) ($cp['value'] ?? 0))) : max(100, (int) ($cp['value'] ?? 0));
                $coupon = $c->coupon_id ? Coupon::find($c->coupon_id) : null;
                if (Coupon::where('shop_id', $shop->id)->where('code', $code)->when($coupon, fn ($q) => $q->where('id', '!=', $coupon->id))->exists()) {
                    throw new TrackingException('coupon_exists', 'Já existe um cupom com esse código.', 409);
                }
                $data = ['shop_id' => $shop->id, 'code' => $code, 'kind' => $ck, 'value' => $val, 'min_cents' => max(0, (int) ($cp['min_cents'] ?? 0)),
                    'max_uses' => ! empty($cp['max_uses']) ? max(1, (int) $cp['max_uses']) : null, 'per_user' => 1,
                    'starts_at' => now(), 'ends_at' => Carbon::parse($cp['ends_at'] ?? now()->addDays(15))->endOfDay(), 'active' => true];
                $coupon = $coupon ? tap($coupon)->update($data) : Coupon::create($data);
                $f['coupon_id'] = $coupon->id;
            }
            $c->fill($f)->save();

            return $c;
        });
    }

    public function send(Shop $shop, int $campaignId, int $by): Campaign
    {
        $c = Campaign::where('shop_id', $shop->id)->findOrFail($campaignId);
        if ($c->status !== 'draft') {
            throw new TrackingException('already_sent', 'Esta campanha já foi enviada.', 409);
        }
        $limit = (int) config('onibus.barbearia.campaigns_per_month', 4);
        if (Campaign::where('shop_id', $shop->id)->where('status', 'sent')->where('sent_at', '>=', now()->subDays(30))->count() >= $limit) {
            throw new TrackingException('campaign_limit', "Limite de {$limit} campanhas em 30 dias, para não incomodar seus clientes.", 422);
        }
        $users = $this->audience($shop, (array) $c->audience);
        if (! $users) {
            throw new TrackingException('empty_audience', 'Nenhum cliente desse público aceitou receber ofertas ainda.', 422);
        }
        $coupon = $c->coupon_id ? Coupon::find($c->coupon_id) : null;
        $product = $c->store_product_id ? StoreProduct::find($c->store_product_id) : null;
        $body = $c->message.($coupon ? "\nCupom: {$coupon->code}".($coupon->ends_at ? ' (até '.$coupon->ends_at->copy()->tz((string) config('onibus.barbearia.timezone', 'America/Sao_Paulo'))->format('d/m').')' : '') : '');
        $link = $product ? '/loja/'.$product->id : '/b/'.$shop->slug;
        $now = now();
        foreach (array_chunk($users, 500) as $chunk) {
            DB::table('bb_notices')->insertOrIgnore(array_map(fn ($uid) => ['user_id' => $uid, 'shop_id' => $shop->id, 'campaign_id' => $c->id, 'kind' => 'offer',
                'title' => mb_substr($shop->name.': '.$c->title, 0, 120), 'body' => mb_substr($body, 0, 600), 'link' => $link, 'created_at' => $now], $chunk));
        }
        $c->update(['status' => 'sent', 'sent_at' => $now, 'recipients' => count($users)]);
        $this->notifier->live('bb.notice', ['kind' => 'offer', 'title' => $c->title], $users);
        $this->audit->log('barbearia.campaign_sent', $c, ['recipients' => count($users)], $by);

        return $c;
    }

    /** Caixa de avisos do cliente. */
    public function notices(User $u): array
    {
        $rows = Notice::where('user_id', $u->id)->orderByDesc('id')->limit(100)->get();

        return ['unread' => Notice::where('user_id', $u->id)->whereNull('read_at')->count(),
            'data' => $rows->map(fn (Notice $n) => ['id' => $n->id, 'kind' => $n->kind, 'title' => $n->title, 'body' => $n->body, 'link' => $n->link,
                'read' => (bool) $n->read_at, 'at' => $n->created_at->toIso8601String()])->values()];
    }

    public function markRead(User $u, ?int $id): void
    {
        Notice::where('user_id', $u->id)->whereNull('read_at')->when($id, fn ($q) => $q->where('id', $id))->update(['read_at' => now()]);
    }

    /** Barbearias que a pessoa segue, com a escolha de ofertas. */
    public function myShops(User $u): array
    {
        return DB::table('bb_follows')->join('bb_shops', 'bb_shops.id', '=', 'bb_follows.shop_id')->where('bb_follows.user_id', $u->id)
            ->get(['bb_shops.id', 'bb_shops.name', 'bb_shops.slug', 'bb_shops.logo_path', 'bb_follows.offers'])
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'slug' => $r->slug, 'logo' => BbMedia::single($r->logo_path), 'offers' => (bool) $r->offers])->all();
    }
}
