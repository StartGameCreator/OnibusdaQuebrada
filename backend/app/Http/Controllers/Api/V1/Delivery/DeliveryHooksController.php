<?php

namespace App\Http\Controllers\Api\V1\Delivery;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Delivery\Payments\DlMercadoPago;
use App\Domains\Delivery\Services\DlAccess;
use App\Domains\Delivery\Services\DlView;
use App\Domains\Delivery\Services\PaymentService;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Retornos do Mercado Pago: aviso de pagamento e ligação da conta da loja. */
class DeliveryHooksController extends Controller
{
    /** POST /delivery/mercadopago/webhook — erro nosso responde 500 para o Mercado Pago mandar de novo. */
    public function webhook(Request $r, PaymentService $payments): JsonResponse
    {
        $out = $payments->webhook(['x-signature' => $r->header('x-signature'), 'x-request-id' => $r->header('x-request-id')], $r->query(), (array) $r->json()->all());

        return response()->json(['ok' => $out !== 'error', 'status' => $out], ['invalid_signature' => 401, 'error' => 500][$out] ?? 200);
    }

    /** GET /delivery/mercadopago/retorno?code&state — volta do OAuth: liga a conta à loja certa e manda para o painel. */
    public function mpReturn(Request $r, DlMercadoPago $mp, DlAccess $access, AuditLogger $audit): RedirectResponse
    {
        try {
            $st = $mp->readState((string) $r->query('state'));
            $user = User::findOrFail($st['user_id']);
            $s = $access->store($user, $st['store_id'], 'mp');
            if (! $r->query('code')) {
                throw new TrackingException('mp_denied', 'Ligação cancelada.', 422);
            }
            $a = $mp->exchange($s->id, (string) $r->query('code'), $user->id);
            $audit->log('delivery.mp_connected', $s, ['mp_user_id' => $a->mp_user_id, 'live' => $a->live_mode], $user->id);

            return redirect()->away(DlView::site("/painel/{$s->id}?aba=pagamentos&mp=ok"));
        } catch (TrackingException $e) {
            return redirect()->away(DlView::site('/painel'.(isset($st) ? "/{$st['store_id']}" : '').'?aba=pagamentos&mp=erro&msg='.rawurlencode($e->getMessage())));
        }
    }
}
