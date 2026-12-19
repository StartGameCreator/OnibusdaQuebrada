<?php

namespace App\Http\Controllers\Api\V1\Internal;

use App\Domains\Marcenaria\Engine\OrderFlow;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\Order;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ADR-086: consultas do WhatsApp CRM (serviço Python em whatsapp-crm/).
 * Token próprio (WHATSAPP_CRM_INTERNAL_TOKEN), comparado em tempo constante; sem token configurado responde 404.
 * Situação de pedido só sai quando o telefone do WhatsApp confere com o do cliente do pedido.
 * Qualquer outra resposta é "não encontrado", para não revelar se o código existe.
 */
class WhatsappCrmController extends Controller
{
    public function orderStatus(Request $request): JsonResponse
    {
        $expected = (string) config('onibus.whatsapp_crm.internal_token');
        abort_if($expected === '', 404);
        abort_unless(hash_equals($expected, (string) $request->bearerToken()), 401);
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

    /** Compara DDD + 8 últimos dígitos (o WhatsApp às vezes omite o 9 dos celulares brasileiros). */
    public static function samePhone(?string $a, ?string $b): bool
    {
        $k = function (?string $p): ?string {
            $p = preg_replace('/\D/', '', (string) $p);
            if (str_starts_with($p, '55') && strlen($p) >= 12) {
                $p = substr($p, 2);
            }

            return strlen($p) >= 10 ? substr($p, 0, 2).substr($p, -8) : null;
        };
        $x = $k($a);

        return $x !== null && $x === $k($b);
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
