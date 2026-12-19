<?php

namespace App\Integrations\Payments;

use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Billing\Models\Invoice;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Http\Request;

/** Produção sem provedor configurado: recusa cobranças com mensagem clara (nunca usa o sandbox). */
final class UnconfiguredPaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'unconfigured';
    }

    public function createCharge(Invoice $invoice, Advertiser $advertiser, string $method): array
    {
        throw new TrackingException('payments_unavailable', 'Pagamentos ainda não estão disponíveis. Fale com o comercial.', 503);
    }

    public function parseWebhook(Request $request): ?array
    {
        return null;
    }
}
