<?php

namespace App\Http\Controllers\Api\V1\Advertising;

use App\Domains\Billing\Models\Payment;
use App\Domains\Billing\Services\BillingService;
use App\Http\Controllers\Controller;
use App\Integrations\Payments\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentWebhookController extends Controller
{
    /** POST /api/v1/payments/webhook — confirmação assíncrona do provedor (autenticada pelo token do provedor) */
    public function __invoke(Request $request, PaymentGateway $gateway, BillingService $billing): JsonResponse
    {
        $event = $gateway->parseWebhook($request);
        if (! $event) {
            return response()->json(['ok' => false], 401);
        }

        $payment = Payment::where('provider', $gateway->name())->where('provider_ref', $event['provider_ref'])->first();
        if ($payment) {
            $billing->applyStatus($payment, $event['status']);
        }

        // Sempre 200 para eventos válidos (evita reenvio infinito de eventos de cobranças desconhecidas)
        return response()->json(['ok' => true]);
    }
}
