<?php

namespace App\Http\Controllers\Api\V1\Internal;

use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Advertising\Models\AdvertisingCampaign;
use App\Domains\Carangos\Models\CarListing;
use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Identity\Models\User;
use App\Domains\Identity\Services\PhoneAccounts;
use App\Domains\Marcenaria\Engine\OrderFlow;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\RealEstate\Models\Property;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * ADR-086: consultas do WhatsApp CRM (serviço Python em whatsapp-crm/).
 * Token próprio (WHATSAPP_CRM_INTERNAL_TOKEN), comparado em tempo constante; sem token configurado responde 404.
 * Situação de pedido só sai quando o telefone do WhatsApp confere com o do cliente do pedido.
 * Qualquer outra resposta é "não encontrado", para não revelar se o código existe.
 */
class WhatsappCrmController extends Controller
{
    private const LIMIT = 10;

    private const CAMPAIGN_STATUS = ['draft' => 'Rascunho', 'pending_payment' => 'Aguardando pagamento', 'pending_review' => 'Em análise',
        'scheduled' => 'Agendada', 'active' => 'No ar', 'paused' => 'Pausada', 'ended' => 'Encerrada', 'rejected' => 'Recusada'];

    private const LISTING_STATUS = ['draft' => 'Rascunho', 'review' => 'Em análise', 'pending' => 'Em análise', 'published' => 'No ar', 'active' => 'No ar',
        'paused' => 'Pausado', 'rejected' => 'Recusado', 'removed' => 'Removido', 'sold' => 'Vendido', 'closed' => 'Encerrado', 'expired' => 'Vencido'];

    public function orderStatus(Request $request): JsonResponse
    {
        $this->authorizeCrm($request);
        $d = $request->validate([
            'code' => ['required', 'string', 'regex:/^PED-[A-Z0-9]{8}$/'],
            'phone' => ['required', 'string', 'regex:/^\d{10,15}$/'],
        ]);

        $order = Order::with(['workshop:id,trade_name', 'customer:id,phone'])->where('code', $d['code'])->first();
        if (! $order || ! $this->phoneMatches($order, $d['phone'])) {
            return response()->json(['data' => null]);
        }
        $next = Delivery::where('order_id', $order->id)->whereNull('completed_at')->whereNotIn('status', ['cancelled', 'failed'])
            ->whereNotNull('scheduled_start')->orderBy('scheduled_start')->first();

        return response()->json(['data' => [
            'code' => $order->code,
            'status' => $order->status,
            'status_label' => OrderFlow::LABELS[$order->status] ?? $order->status,
            'workshop' => $order->workshop?->trade_name,
            'updated_at' => $order->updated_at?->toIso8601String(),
            'delivery_at' => $next?->scheduled_start?->toIso8601String(),
        ]]);
    }

    /**
     * Ficha do cliente no atendimento (ADR-098): pedidos do Marceneiros e anúncios das contas com esse telefone.
     * Sai só o que a equipe precisa para atender: sem valor de pedido, endereço, documento ou e-mail.
     */
    public function customer(Request $request, PhoneAccounts $phones): JsonResponse
    {
        $this->authorizeCrm($request);
        $phone = $request->validate(['phone' => ['required', 'string', 'regex:/^\d{10,15}$/']])['phone'];

        $users = User::whereIn('id', $phones->userIds($phone))->orderBy('id')->limit(5)->get(['id', 'name', 'created_at']);
        $ids = $users->pluck('id');
        $orders = Order::with(['workshop:id,trade_name', 'customer:id,phone'])
            ->whereIn('customer_user_id', [...$ids, ...$phones->workshopCustomerIds($phone)])->latest('id')->limit(50)->get()
            ->filter(fn (Order $o) => $this->phoneMatches($o, $phone))->take(self::LIMIT);
        $campaigns = AdvertisingCampaign::with('plan:id,name')->whereIn('advertiser_id', Advertiser::whereIn('user_id', $ids)->select('id'))
            ->latest('id')->limit(self::LIMIT)->get();

        return response()->json(['data' => [
            'accounts' => $users->map(fn (User $u) => ['first_name' => Str::before(trim($u->name).' ', ' '), 'since' => $u->created_at?->toIso8601String()])->values(),
            'orders' => $orders->map(fn (Order $o) => [
                'code' => $o->code, 'status_label' => OrderFlow::LABELS[$o->status] ?? $o->status, 'workshop' => $o->workshop?->trade_name,
                'created_at' => $o->created_at?->toIso8601String(), 'updated_at' => $o->updated_at?->toIso8601String(),
            ])->values(),
            'campaigns' => $campaigns->map(fn (AdvertisingCampaign $c) => [
                'name' => $c->name, 'plan' => $c->plan?->name, 'status_label' => self::CAMPAIGN_STATUS[$c->status] ?? $c->status,
                'starts_on' => $c->starts_on->toDateString(), 'ends_on' => $c->ends_on->toDateString(),
            ])->values(),
            'listings' => [
                ...$this->listings(CarListing::class, $ids, 'Carangos', 'carangos_frontend_url', '/veiculo/', 'published'),
                ...$this->listings(Property::class, $ids, 'Imóveis', 'realestate_frontend_url', '/imovel/', 'published'),
                ...$this->listings(GambiraListing::class, $ids, 'Gambiras', 'gambiras_frontend_url', '/anuncio/', 'active'),
            ],
        ]]);
    }

    /** @param class-string<Model> $model */
    private function listings(string $model, Collection $ids, string $site, string $urlKey, string $path, string $live): array
    {
        return $model::query()->whereIn('user_id', $ids)->latest('id')->limit(self::LIMIT)
            ->get(['id', 'slug', 'title', 'status', 'price_cents', 'expires_at'])
            ->map(fn (Model $l) => [
                'site' => $site, 'title' => $l->title, 'status_label' => self::LISTING_STATUS[$l->status] ?? $l->status,
                'price_cents' => $l->price_cents === null ? null : (int) $l->price_cents,
                'expires_at' => $l->expires_at?->toIso8601String(),
                'url' => $l->status === $live ? rtrim((string) config('onibus.'.$urlKey), '/')."{$path}{$l->slug}-{$l->id}" : null,
            ])->all();
    }

    private function authorizeCrm(Request $request): void
    {
        $expected = (string) config('onibus.whatsapp_crm.internal_token');
        abort_if($expected === '', 404);
        abort_unless(hash_equals($expected, (string) $request->bearerToken()), 401);
    }

    /** Compara DDD + 8 últimos dígitos. */
    public static function samePhone(?string $a, ?string $b): bool
    {
        $x = PhoneAccounts::key($a);

        return $x !== null && $x === PhoneAccounts::key($b);
    }

    private function phoneMatches(Order $order, string $phone): bool
    {
        if (self::samePhone($order->customer?->phone, $phone)) {
            return true;
        }
        if (! $order->customer_user_id) {
            return false;
        }

        return Customer::where('workshop_id', $order->workshop_id)->where('user_id', $order->customer_user_id)->get(['id', 'phone'])
            ->contains(fn (Customer $c) => self::samePhone($c->phone, $phone));
    }
}
