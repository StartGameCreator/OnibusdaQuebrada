<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Botecos\Engine\Hours;
use App\Domains\Delivery\Models\Coupon;
use App\Domains\Delivery\Models\Product;
use App\Domains\Delivery\Models\Promotion;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;

/** Cupons (da loja ou da plataforma) e promoções automáticas da loja. */
class PromoService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public static function rules(): array
    {
        return ['kind' => ['required', 'in:percent,fixed,free_delivery'], 'value' => ['nullable', 'integer', 'between:0,10000000'], 'min_cents' => ['nullable', 'integer', 'between:0,10000000'], 'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date'], 'active' => ['nullable', 'boolean']];
    }

    private function common(array $d): array
    {
        $v = $d['kind'] === 'free_delivery' ? 0 : (int) ($d['value'] ?? 0);
        if ($d['kind'] === 'percent' && ($v < 1 || $v > 10000)) {
            throw new TrackingException('invalid_value', 'O desconto precisa ficar entre 0,01% e 100%.', 422);
        }
        if ($d['kind'] === 'fixed' && $v < 1) {
            throw new TrackingException('invalid_value', 'Informe o valor do desconto.', 422);
        }
        if (! empty($d['starts_at']) && ! empty($d['ends_at']) && strtotime($d['ends_at']) <= strtotime($d['starts_at'])) {
            throw new TrackingException('invalid_dates', 'O fim precisa ser depois do começo.', 422);
        }

        return ['kind' => $d['kind'], 'value' => $v, 'min_cents' => (int) ($d['min_cents'] ?? 0), 'starts_at' => $d['starts_at'] ?? null, 'ends_at' => $d['ends_at'] ?? null, 'active' => (bool) ($d['active'] ?? true)];
    }

    /**
     * Quem paga: cupom da loja é pago pela loja. Só a equipe define parte paga pela plataforma, e cupom sem loja sai
     * inteiro da plataforma, a não ser que a equipe tenha combinado outra divisão.
     */
    public function saveCoupon(?Store $s, array $d, ?int $id, int $by, bool $staff = false): Coupon
    {
        $code = (string) preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($d['code']));
        if (strlen($code) < 3 || strlen($code) > 30) {
            throw new TrackingException('invalid_code', 'O código precisa ter de 3 a 30 letras ou números.', 422);
        }
        $c = $id ? Coupon::where('store_id', $s?->id)->findOrFail($id) : new Coupon(['store_id' => $s?->id, 'created_by' => $by]);
        if (Coupon::where('store_id', $s?->id)->where('code', $code)->where('id', '!=', $c->id ?? 0)->exists()) {
            throw new TrackingException('duplicate_code', 'Já existe um cupom com este código.', 422);
        }
        $userId = null;
        if ($staff && ! empty($d['user_email'])) {
            $userId = User::whereRaw('lower(email) = ?', [mb_strtolower(trim($d['user_email']))])->value('id') ?? throw new TrackingException('user_not_found', 'Nenhuma conta com este e-mail.', 422);
        }
        $c->fill($this->common($d) + ['code' => $code, 'title' => DlCatalog::clean($d['title'], 100) ?? $code, 'max_discount_cents' => $d['kind'] === 'percent' ? ($d['max_discount_cents'] ?? null) ?: null : null, 'first_order' => (bool) ($d['first_order'] ?? false), 'total_limit' => ($d['total_limit'] ?? null) ?: null,
            'per_user' => max(1, (int) ($d['per_user'] ?? 1)), 'stackable' => (bool) ($d['stackable'] ?? false), 'listed' => (bool) ($d['listed'] ?? true), 'category_id' => $staff && ! $s ? ($d['category_id'] ?? null) : null,
            'platform_share_bp' => $staff ? (int) ($d['platform_share_bp'] ?? ($s ? 0 : 10000)) : ($c->exists ? $c->platform_share_bp : 0)] + (($staff && array_key_exists('user_email', $d)) || ! $c->exists ? ['user_id' => $userId] : []));
        $c->save();
        $this->audit->log($id ? 'delivery.coupon_updated' : 'delivery.coupon_created', $c, $c->only(['store_id', 'code', 'kind', 'value', 'platform_share_bp', 'active']), $by);

        return $c;
    }

    /** Cupom usado não some: é desligado e fica no histórico dos pedidos. */
    public function deleteCoupon(?Store $s, int $id, int $by): void
    {
        $c = Coupon::where('store_id', $s?->id)->findOrFail($id);
        $c->used > 0 || $c->uses()->exists() ? $c->update(['active' => false]) : $c->delete();
        $this->audit->log('delivery.coupon_deleted', $c, ['code' => $c->code], $by);
    }

    public function savePromotion(Store $s, array $d, ?int $id, int $by): Promotion
    {
        $p = $id ? Promotion::where('store_id', $s->id)->findOrFail($id) : new Promotion(['store_id' => $s->id]);
        if (! $id && $s->promotions()->count() >= 30) {
            throw new TrackingException('too_many', 'Limite de 30 promoções por loja.', 422);
        }
        $products = Product::where('store_id', $s->id)->whereIn('id', (array) ($d['product_ids'] ?? []))->pluck('id')->all();
        if (! empty($d['product_ids']) && ! $products) {
            throw new TrackingException('invalid_products', 'Escolha produtos desta loja.', 422);
        }
        if ($d['kind'] === 'free_delivery') {
            $products = [];
        }
        if (empty($d['from_time']) !== empty($d['to_time'])) {
            throw new TrackingException('invalid_time', 'Informe o horário de começo e de fim, ou deixe os dois vazios.', 422);
        }
        $p->fill($this->common($d) + ['name' => DlCatalog::clean($d['name'], 100) ?? 'Promoção', 'product_ids' => $products ?: null, 'days' => array_values(array_intersect(Hours::DAYS, (array) ($d['days'] ?? []))) ?: null, 'from_time' => ($d['from_time'] ?? null) ?: null, 'to_time' => ($d['to_time'] ?? null) ?: null]);
        $p->save();
        $this->audit->log('delivery.promotion_saved', $p, $p->only(['store_id', 'kind', 'value', 'active']), $by);

        return $p;
    }

    public function deletePromotion(Store $s, int $id, int $by): void
    {
        $p = Promotion::where('store_id', $s->id)->findOrFail($id);
        $p->delete();
        $this->audit->log('delivery.promotion_deleted', $p, ['name' => $p->name], $by);
    }
}
