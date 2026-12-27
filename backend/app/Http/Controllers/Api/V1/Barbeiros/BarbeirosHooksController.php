<?php

namespace App\Http\Controllers\Api\V1\Barbeiros;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Payments\BbMercadoPago;
use App\Domains\Barbearia\Services\BookingService;
use App\Domains\Barbearia\Services\ShopAccess;
use App\Domains\Barbearia\Store\NuvemshopStore;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Retornos de terceiros: webhook e OAuth do Mercado Pago (barbearias) e instalação do app na Nuvemshop (plataforma). */
class BarbeirosHooksController extends Controller
{
    public function webhook(Request $r, BookingService $booking): JsonResponse
    {
        $out = $booking->webhook(['x-signature' => $r->header('x-signature'), 'x-request-id' => $r->header('x-request-id')], $r->query(), (array) $r->json()->all());

        return response()->json(['ok' => $out !== 'retry', 'status' => $out], ['invalid_signature' => 401, 'retry' => 500][$out] ?? 200);
    }

    /** GET /barbeiros/mercadopago/retorno?code&state — volta do OAuth: liga a conta e manda para o painel. */
    public function mpReturn(Request $r, BbMercadoPago $mp, ShopAccess $access, AuditLogger $audit): RedirectResponse
    {
        $front = rtrim((string) config('onibus.barbeiros_frontend_url'), '/');
        try {
            $s = $mp->readState((string) $r->query('state'));
            $user = User::findOrFail($s['user_id']);
            $access->member($user, $s['shop_id'], 'payments.connect');
            if (! $r->query('code')) {
                throw new TrackingException('mp_denied', 'Ligação cancelada.', 422);
            }
            $mp->exchange($s['shop_id'], (string) $r->query('code'));
            $audit->log('barbearia.mp_connected', Shop::find($s['shop_id']), [], $user->id);

            return redirect()->away("{$front}/painel/{$s['shop_id']}/pagamentos?mp=ok");
        } catch (TrackingException $e) {
            return redirect()->away("{$front}/painel?mp=erro&msg=".rawurlencode($e->getMessage()));
        }
    }

    /** GET /barbeiros/nuvemshop/retorno?code&state — instalação do app na loja da plataforma. */
    public function nuvemshopReturn(Request $r, NuvemshopStore $store): RedirectResponse
    {
        $admin = rtrim((string) config('onibus.frontend_url'), '/').'/admin/barbeiros';
        try {
            $store->connect((string) $r->query('code'), (string) $r->query('state'));
            try {
                $store->sync();
            } catch (TrackingException) {
                // a sincronização pode ser refeita pelo painel; a ligação já ficou salva
            }

            return redirect()->away("{$admin}?loja=ok");
        } catch (TrackingException $e) {
            return redirect()->away("{$admin}?loja=erro&msg=".rawurlencode($e->getMessage()));
        }
    }
}
