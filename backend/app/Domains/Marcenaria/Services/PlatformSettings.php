<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Models\Setting;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Cache;

/**
 * Regras comerciais do Marceneiros (seção 23): só o superadmin/administrador do Marceneiros altera.
 * Nenhum percentual ou preço fica fixo no código: sem valor definido, o recurso fica desligado.
 */
class PlatformSettings
{
    /** chave → [rótulo, tipo, mínimo, máximo] */
    public const KEYS = [
        'commission_bp' => ['Comissão da plataforma por venda (pontos-base: 100 = 1%)', 'int', 0, 5000],
        'commission_min_cents' => ['Comissão mínima por venda (centavos)', 'int', 0, 1000000],
        'workshop_review_required' => ['Nova vitrine precisa de aprovação da equipe', 'bool', null, null],
        'featured_price_week_cents' => ['Preço do destaque de vitrine por semana (centavos)', 'int', 0, 10000000],
        'ai_credit_price_cents' => ['Preço de 1 crédito de IA (centavos)', 'int', 0, 100000],
        'ai_free_credits_month' => ['Créditos de IA grátis por mês para clientes', 'int', 0, 1000],
        'quote_validity_days' => ['Validade padrão dos orçamentos (dias)', 'int', 1, 180],
        'quote_requests_per_day' => ['Pedidos de orçamento por cliente por dia', 'int', 1, 100],
        'digital_product_commission_bp' => ['Comissão sobre projetos digitais (pontos-base)', 'int', 0, 5000],
        'supplier_ads_enabled' => ['Publicidade de fornecedores ligada', 'bool', null, null],
        'wallet_topup_min_cents' => ['Recarga online mínima da carteira (centavos)', 'int', 100, 10000000],
        'erp_module_gating' => ['ERP: limitar módulos pelo plano (desligado = todos os módulos liberados para todas as marcenarias)', 'bool', null, null],
        'offline_payment_allowed' => ['Marcenaria pode dar baixa de pagamento feito fora da plataforma (comissão fica a faturar)', 'bool', null, null],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public function all(): array
    {
        return Cache::remember('mc:settings', 300, fn () => Setting::all()->mapWithKeys(fn ($s) => [$s->key => $s->value])->all());
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function int(string $key): ?int
    {
        $v = $this->get($key);

        return $v === null ? null : (int) $v;
    }

    public function bool(string $key, bool $default): bool
    {
        $v = $this->get($key);

        return $v === null ? $default : (bool) $v;
    }

    /** @param array<string, mixed> $values */
    public function set(array $values, int $userId): array
    {
        foreach ($values as $key => $value) {
            [$label, $type, $min, $max] = self::KEYS[$key] ?? throw new TrackingException('unknown_setting', "Regra desconhecida: {$key}", 422);
            if ($value === null || $value === '') {
                Setting::whereKey($key)->delete();

                continue;
            }
            if ($type === 'int') {
                if (! is_numeric($value) || (int) $value < $min || (int) $value > $max) {
                    throw new TrackingException('invalid_setting', "{$label}: valor entre {$min} e {$max}.", 422);
                }
                $value = (int) $value;
            } else {
                $value = (bool) $value;
            }
            Setting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $userId]);
        }
        Cache::forget('mc:settings');
        $this->audit->log('marcenaria.settings_updated', null, ['keys' => array_keys($values)], $userId);

        return $this->describe();
    }

    public function describe(): array
    {
        $v = $this->all();

        return collect(self::KEYS)->map(fn ($d, $k) => ['key' => $k, 'label' => $d[0], 'type' => $d[1], 'min' => $d[2], 'max' => $d[3], 'value' => $v[$k] ?? null])->values()->all();
    }
}
